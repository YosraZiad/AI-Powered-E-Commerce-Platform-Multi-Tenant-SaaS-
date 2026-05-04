<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Tenant;
use App\Services\AiAssistantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;

class AiController extends Controller
{
    public function __construct(private readonly AiAssistantService $assistant)
    {
    }

    public function recommendations(Request $request): JsonResponse
    {
        /** @var Tenant $tenant */
        $tenant = app('currentTenant');

        $validator = Validator::make($request->all(), [
            'query' => ['nullable', 'string', 'max:120'],
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:12'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $filters = $validator->validated();
        $limit = (int) ($filters['limit'] ?? 6);
        $queryText = trim((string) ($filters['query'] ?? ''));
        $seedProductId = isset($filters['product_id']) ? (int) $filters['product_id'] : null;

        $cacheKey = 'ai:recommendations:tenant:'.$tenant->id.':'.md5(json_encode([
            'q' => $queryText,
            'seed' => $seedProductId,
            'limit' => $limit,
        ]));

        $payload = Cache::remember($cacheKey, now()->addMinutes(10), function () use ($queryText, $seedProductId, $limit, $tenant) {
            $seedProduct = null;
            $query = Product::query()
                ->with('category')
                ->where('status', 'active')
                ->where('stock', '>', 0)
                ->withCount('orderItems as sales_count');

            if ($seedProductId) {
                $seedProduct = Product::query()->with('category')->find($seedProductId);
                if ($seedProduct) {
                    $query->where('id', '!=', $seedProduct->id);
                    if ($seedProduct->category_id) {
                        $query->where('category_id', $seedProduct->category_id);
                    }
                }
            }

            if ($queryText !== '') {
                $query->where(function ($subQuery) use ($queryText) {
                    $subQuery->where('name', 'like', "%{$queryText}%")
                        ->orWhere('description', 'like', "%{$queryText}%");
                });
            }

            $products = $query
                ->orderByDesc('sales_count')
                ->orderByDesc('created_at')
                ->limit($limit)
                ->get();

            if ($products->isEmpty()) {
                $products = Product::query()
                    ->with('category')
                    ->where('status', 'active')
                    ->where('stock', '>', 0)
                    ->withCount('orderItems as sales_count')
                    ->orderByDesc('sales_count')
                    ->orderByDesc('created_at')
                    ->limit($limit)
                    ->get();
            }

            $serializedProducts = $products->map(function (Product $product) {
                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'description' => $product->description,
                    'price' => (float) $product->price,
                    'stock' => $product->stock,
                    'category' => $product->category?->name,
                    'images' => $product->images,
                    'sales_count' => (int) ($product->sales_count ?? 0),
                ];
            })->values()->all();

            $note = $this->assistant->generateRecommendationsNote(
                $tenant,
                $serializedProducts,
                [
                    'query' => $queryText,
                    'seed_product' => $seedProduct ? [
                        'id' => $seedProduct->id,
                        'name' => $seedProduct->name,
                    ] : null,
                ],
            );

            return [
                'products' => $serializedProducts,
                'note' => $note,
            ];
        });

        return response()->json([
            'tenant' => [
                'id' => $tenant->id,
                'subdomain' => $tenant->subdomain,
            ],
            'data' => $payload,
        ]);
    }

    public function chat(Request $request): JsonResponse
    {
        /** @var Tenant $tenant */
        $tenant = app('currentTenant');

        $validator = Validator::make($request->all(), [
            'message' => ['required', 'string', 'max:2000'],
            'history' => ['nullable', 'array', 'max:20'],
            'history.*.role' => ['required_with:history', 'in:user,assistant'],
            'history.*.content' => ['required_with:history', 'string', 'max:2000'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $payload = $validator->validated();
        $message = trim((string) $payload['message']);
        $history = (array) ($payload['history'] ?? []);

        $catalog = Product::query()
            ->where('status', 'active')
            ->where('stock', '>', 0)
            ->with('category')
            ->orderByDesc('created_at')
            ->limit(12)
            ->get()
            ->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'price' => (float) $product->price,
                'category' => $product->category?->name,
            ])
            ->values()
            ->all();

        $cacheKey = 'ai:chat:tenant:'.$tenant->id.':'.md5(json_encode([
            'message' => $message,
            'history' => $history,
        ]));

        $reply = Cache::remember($cacheKey, now()->addMinutes(3), function () use ($tenant, $message, $history, $catalog) {
            return $this->assistant->generateChatReply($tenant, $message, $history, $catalog);
        });

        return response()->json([
            'tenant' => [
                'id' => $tenant->id,
                'subdomain' => $tenant->subdomain,
            ],
            'data' => [
                'reply' => $reply,
            ],
        ]);
    }
}
