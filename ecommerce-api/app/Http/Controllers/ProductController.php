<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ProductController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var Tenant $tenant */
        $tenant = app('currentTenant');
        $query = Product::query()->with(['category', 'tenant']);

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->integer('category_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('search')) {
            $search = $request->string('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $sortBy = (string) $request->string('sort_by', 'created_at');
        $sortDirection = strtolower((string) $request->string('sort_dir', 'desc'));

        $allowedSortBy = ['created_at', 'name', 'price'];
        if (! in_array($sortBy, $allowedSortBy, true)) {
            $sortBy = 'created_at';
        }

        if (! in_array($sortDirection, ['asc', 'desc'], true)) {
            $sortDirection = 'desc';
        }

        $query->orderBy($sortBy, $sortDirection);

        $products = $query->paginate((int) $request->integer('per_page', 15));

        return response()->json([
            'tenant' => [
                'id' => $tenant->id,
                'subdomain' => $tenant->subdomain,
            ],
            'data' => $products,
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        /** @var Tenant $tenant */
        $tenant = app('currentTenant');
        $query = Product::query()->with(['category', 'tenant'])->where('id', $id);

        $product = $query->first();

        if (! $product) {
            return response()->json([
                'message' => 'Product not found.',
            ], 404);
        }

        return response()->json([
            'tenant' => [
                'id' => $tenant->id,
                'subdomain' => $tenant->subdomain,
            ],
            'data' => $product,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var Tenant $tenant */
        $tenant = app('currentTenant');

        $validator = Validator::make($request->all(), [
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'stock' => ['nullable', 'integer', 'min:0'],
            'images' => ['nullable', 'array'],
            'images.*' => ['string'],
            'custom_fields' => ['nullable', 'array'],
            'status' => ['nullable', 'in:active,inactive,out_of_stock'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();
        $data['tenant_id'] = $tenant->id;

        if (! empty($data['category_id'])) {
            $belongsToTenant = Category::query()
                ->where('id', $data['category_id'])
                ->exists();

            if (! $belongsToTenant) {
                return response()->json([
                    'message' => 'Selected category does not belong to the tenant.',
                ], 422);
            }
        }

        $baseSlug = ! empty($data['slug']) ? Str::slug($data['slug']) : Str::slug($data['name']);
        $slug = $baseSlug;
        $counter = 1;

        while (Product::query()
            ->where('slug', $slug)
            ->exists()) {
            $slug = $baseSlug.'-'.$counter;
            $counter++;
        }

        $data['slug'] = $slug;
        $data['stock'] = $data['stock'] ?? 0;
        $data['status'] = $data['status'] ?? 'active';

        $product = Product::create($data)->load(['category', 'tenant']);

        return response()->json([
            'message' => 'Product created successfully.',
            'tenant' => [
                'id' => $tenant->id,
                'subdomain' => $tenant->subdomain,
            ],
            'data' => $product,
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        /** @var Tenant $tenant */
        $tenant = app('currentTenant');

        $product = Product::query()->where('id', $id)->first();

        if (! $product) {
            return response()->json(['message' => 'Product not found.'], 404);
        }

        $validator = Validator::make($request->all(), [
            'category_id'   => ['nullable', 'integer', 'exists:categories,id'],
            'name'          => ['sometimes', 'required', 'string', 'max:255'],
            'slug'          => ['nullable', 'string', 'max:255'],
            'description'   => ['nullable', 'string'],
            'price'         => ['sometimes', 'required', 'numeric', 'min:0'],
            'stock'         => ['nullable', 'integer', 'min:0'],
            'images'        => ['nullable', 'array'],
            'images.*'      => ['string'],
            'custom_fields' => ['nullable', 'array'],
            'status'        => ['nullable', 'in:active,inactive,out_of_stock'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();

        if (! empty($data['category_id'])) {
            $belongsToTenant = Category::query()
                ->where('id', $data['category_id'])
                ->exists();

            if (! $belongsToTenant) {
                return response()->json([
                    'message' => 'Selected category does not belong to the tenant.',
                ], 422);
            }
        }

        if (isset($data['name']) && ! isset($data['slug'])) {
            $baseSlug = Str::slug($data['name']);
            $slug = $baseSlug;
            $counter = 1;
            while (Product::query()->where('slug', $slug)->where('id', '!=', $product->id)->exists()) {
                $slug = $baseSlug.'-'.$counter;
                $counter++;
            }
            $data['slug'] = $slug;
        } elseif (isset($data['slug'])) {
            $baseSlug = Str::slug($data['slug']);
            $slug = $baseSlug;
            $counter = 1;
            while (Product::query()->where('slug', $slug)->where('id', '!=', $product->id)->exists()) {
                $slug = $baseSlug.'-'.$counter;
                $counter++;
            }
            $data['slug'] = $slug;
        }

        $product->update($data);
        $product->load(['category', 'tenant']);

        return response()->json([
            'message' => 'Product updated successfully.',
            'tenant'  => [
                'id'        => $tenant->id,
                'subdomain' => $tenant->subdomain,
            ],
            'data' => $product,
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        /** @var Tenant $tenant */
        $tenant = app('currentTenant');

        $product = Product::query()->where('id', $id)->first();

        if (! $product) {
            return response()->json(['message' => 'Product not found.'], 404);
        }

        $product->delete();

        return response()->json([
            'message' => 'Product deleted successfully.',
            'tenant'  => [
                'id'        => $tenant->id,
                'subdomain' => $tenant->subdomain,
            ],
        ]);
    }
}
