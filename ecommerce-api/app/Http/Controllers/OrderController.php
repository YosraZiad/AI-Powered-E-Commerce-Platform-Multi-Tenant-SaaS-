<?php

namespace App\Http\Controllers;

use App\Models\Cart;
use App\Models\Order;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var Tenant $tenant */
        $tenant = app('currentTenant');
        $user = $request->user();

        $query = Order::query()->with(['items.product', 'user']);

        if ($user->role !== 'admin') {
            $query->where('user_id', $user->id);
        }

        $validator = Validator::make($request->all(), $this->orderFilterRules());

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $filters = $validator->validated();
        $this->applyOrderFilters($query, $filters);
        $this->applyOrderSorting($query, $filters);

        $orders = $query->paginate((int) $request->integer('per_page', 15));

        return response()->json([
            'tenant' => [
                'id' => $tenant->id,
                'subdomain' => $tenant->subdomain,
            ],
            'data' => $orders,
        ]);
    }

    public function summary(Request $request): JsonResponse
    {
        /** @var Tenant $tenant */
        $tenant = app('currentTenant');
        $user = $request->user();

        $query = Order::query();
        if ($user->role !== 'admin') {
            $query->where('user_id', $user->id);
        }

        $validator = Validator::make($request->all(), $this->orderFilterRules());
        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $filters = $validator->validated();
        $this->applyOrderFilters($query, $filters);

        $trendBaseQuery = Order::query();
        if ($user->role !== 'admin') {
            $trendBaseQuery->where('user_id', $user->id);
        }
        $this->applyOrderFilters($trendBaseQuery, $filters, false);

        $trendDays = (int) ($filters['trend_days'] ?? 14);

        $totalOrders = (clone $query)->count();
        $totalRevenue = (float) (clone $query)->sum('total');
        $uniqueCustomers = (clone $query)->distinct('user_id')->count('user_id');
        $avgOrderValue = $totalOrders > 0 ? $totalRevenue / $totalOrders : 0.0;

        $today = Carbon::today()->toDateString();
        $weekFrom = Carbon::today()->subDays(6)->toDateString();
        $monthFrom = Carbon::today()->subDays(29)->toDateString();
        $previousWeekFrom = Carbon::today()->subDays(13)->toDateString();
        $previousWeekTo = Carbon::today()->subDays(7)->toDateString();
        $previousMonthFrom = Carbon::today()->subDays(59)->toDateString();
        $previousMonthTo = Carbon::today()->subDays(30)->toDateString();

        $todayOrders = (clone $trendBaseQuery)->whereDate('created_at', $today)->count();
        $todayRevenue = (float) (clone $trendBaseQuery)->whereDate('created_at', $today)->sum('total');
        $last7Orders = (clone $trendBaseQuery)->whereDate('created_at', '>=', $weekFrom)->count();
        $last7Revenue = (float) (clone $trendBaseQuery)->whereDate('created_at', '>=', $weekFrom)->sum('total');
        $last30Orders = (clone $trendBaseQuery)->whereDate('created_at', '>=', $monthFrom)->count();
        $last30Revenue = (float) (clone $trendBaseQuery)->whereDate('created_at', '>=', $monthFrom)->sum('total');

        $previous7Orders = (clone $trendBaseQuery)
            ->whereDate('created_at', '>=', $previousWeekFrom)
            ->whereDate('created_at', '<=', $previousWeekTo)
            ->count();
        $previous7Revenue = (float) (clone $trendBaseQuery)
            ->whereDate('created_at', '>=', $previousWeekFrom)
            ->whereDate('created_at', '<=', $previousWeekTo)
            ->sum('total');

        $previous30Orders = (clone $trendBaseQuery)
            ->whereDate('created_at', '>=', $previousMonthFrom)
            ->whereDate('created_at', '<=', $previousMonthTo)
            ->count();
        $previous30Revenue = (float) (clone $trendBaseQuery)
            ->whereDate('created_at', '>=', $previousMonthFrom)
            ->whereDate('created_at', '<=', $previousMonthTo)
            ->sum('total');

        $trendSeries = $this->buildTrendSeries($trendBaseQuery, $trendDays);

        return response()->json([
            'tenant' => [
                'id' => $tenant->id,
                'subdomain' => $tenant->subdomain,
            ],
            'data' => [
                'total_orders' => $totalOrders,
                'total_revenue' => round($totalRevenue, 2),
                'avg_order_value' => round($avgOrderValue, 2),
                'unique_customers' => $uniqueCustomers,
                'kpis' => [
                    'today' => [
                        'orders' => $todayOrders,
                        'revenue' => round($todayRevenue, 2),
                    ],
                    'last_7_days' => [
                        'orders' => $last7Orders,
                        'revenue' => round($last7Revenue, 2),
                    ],
                    'last_30_days' => [
                        'orders' => $last30Orders,
                        'revenue' => round($last30Revenue, 2),
                    ],
                ],
                'trend' => [
                    'days' => $trendDays,
                    'series' => $trendSeries,
                ],
                'period_comparison' => [
                    'last_7_days' => [
                        'orders_growth_pct' => $this->growthPercent($previous7Orders, $last7Orders),
                        'revenue_growth_pct' => $this->growthPercent($previous7Revenue, $last7Revenue),
                        'current_orders' => $last7Orders,
                        'previous_orders' => $previous7Orders,
                        'current_revenue' => round($last7Revenue, 2),
                        'previous_revenue' => round($previous7Revenue, 2),
                    ],
                    'last_30_days' => [
                        'orders_growth_pct' => $this->growthPercent($previous30Orders, $last30Orders),
                        'revenue_growth_pct' => $this->growthPercent($previous30Revenue, $last30Revenue),
                        'current_orders' => $last30Orders,
                        'previous_orders' => $previous30Orders,
                        'current_revenue' => round($last30Revenue, 2),
                        'previous_revenue' => round($previous30Revenue, 2),
                    ],
                ],
            ],
        ]);
    }

    public function exportCsv(Request $request)
    {
        $user = $request->user();

        $query = Order::query();
        if ($user->role !== 'admin') {
            $query->where('user_id', $user->id);
        }

        $validator = Validator::make($request->all(), $this->orderFilterRules());

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $filters = $validator->validated();
        $this->applyOrderFilters($query, $filters);
        $this->applyOrderSorting($query, $filters);

        $orders = $query->get([
            'id',
            'order_number',
            'user_id',
            'total',
            'status',
            'payment_status',
            'created_at',
        ]);

        $rows = [];
        $rows[] = 'id,order_number,user_id,total,status,payment_status,created_at';
        foreach ($orders as $order) {
            $rows[] = implode(',', [
                $this->csvValue((string) $order->id),
                $this->csvValue((string) $order->order_number),
                $this->csvValue((string) $order->user_id),
                $this->csvValue((string) $order->total),
                $this->csvValue((string) $order->status),
                $this->csvValue((string) $order->payment_status),
                $this->csvValue((string) optional($order->created_at)->toDateTimeString()),
            ]);
        }

        return response(implode("\n", $rows)."\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="orders-export-'.now()->format('Ymd_His').'.csv"',
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        /** @var Tenant $tenant */
        $tenant = app('currentTenant');
        $user = $request->user();

        $order = Order::query()->with(['items.product', 'user'])->find($id);
        if (! $order) {
            return response()->json(['message' => 'Order not found.'], 404);
        }

        if ($user->role !== 'admin' && $order->user_id !== $user->id) {
            return response()->json(['message' => 'Order not found.'], 404);
        }

        return response()->json([
            'tenant' => [
                'id' => $tenant->id,
                'subdomain' => $tenant->subdomain,
            ],
            'data' => $order,
        ]);
    }

    public function checkout(Request $request): JsonResponse
    {
        /** @var Tenant $tenant */
        $tenant = app('currentTenant');

        $validator = Validator::make($request->all(), [
            'shipping_address' => ['required', 'array'],
            'shipping_address.country' => ['nullable', 'string', 'max:100'],
            'shipping_address.city' => ['nullable', 'string', 'max:100'],
            'shipping_address.street' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = $request->user();

        $cart = Cart::query()->with(['items.product'])->where('user_id', $user->id)->first();
        if (! $cart || $cart->items->isEmpty()) {
            return response()->json(['message' => 'Cart is empty.'], 422);
        }

        $order = DB::transaction(function () use ($cart, $user, $validator) {
            $freshCartTotal = (float) $cart->items->sum(function ($item) {
                return $item->price * $item->quantity;
            });

            $order = Order::create([
                'user_id' => $user->id,
                'order_number' => $this->generateOrderNumber(),
                'total' => $freshCartTotal,
                'status' => 'pending',
                'payment_status' => 'pending',
                'shipping_address' => $validator->validated()['shipping_address'],
            ]);

            foreach ($cart->items as $item) {
                $order->items()->create([
                    'product_id' => $item->product_id,
                    'quantity' => $item->quantity,
                    'price' => $item->price,
                ]);
            }

            $cart->items()->delete();
            $cart->update(['total' => 0]);

            return $order;
        });

        $order->load(['items.product', 'user']);

        return response()->json([
            'message' => 'Order placed successfully.',
            'tenant' => [
                'id' => $tenant->id,
                'subdomain' => $tenant->subdomain,
            ],
            'data' => $order,
        ], 201);
    }

    public function updateStatus(Request $request, int $id): JsonResponse
    {
        /** @var Tenant $tenant */
        $tenant = app('currentTenant');

        $validator = Validator::make($request->all(), [
            'status' => ['nullable', 'in:pending,processing,shipped,delivered,cancelled'],
            'payment_status' => ['nullable', 'in:pending,paid,failed,refunded'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();
        if (empty($data)) {
            return response()->json([
                'message' => 'No status fields provided.',
            ], 422);
        }

        $order = Order::query()->with(['items.product', 'user'])->find($id);
        if (! $order) {
            return response()->json(['message' => 'Order not found.'], 404);
        }

        $order->update($data);

        return response()->json([
            'message' => 'Order status updated successfully.',
            'tenant' => [
                'id' => $tenant->id,
                'subdomain' => $tenant->subdomain,
            ],
            'data' => $order,
        ]);
    }

    private function generateOrderNumber(): string
    {
        do {
            $number = 'ORD-'.strtoupper(Str::random(10));
        } while (Order::withoutGlobalScope('tenant')->where('order_number', $number)->exists());

        return $number;
    }

    private function applyOrderFilters($query, array $filters, bool $includeDateFilters = true): void
    {
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['payment_status'])) {
            $query->where('payment_status', $filters['payment_status']);
        }

        if (! empty($filters['user_id'])) {
            $query->where('user_id', (int) $filters['user_id']);
        }

        if ($includeDateFilters) {
            if (! empty($filters['from_date'])) {
                $query->whereDate('created_at', '>=', $filters['from_date']);
            }

            if (! empty($filters['to_date'])) {
                $query->whereDate('created_at', '<=', $filters['to_date']);
            }
        }
    }

    private function applyOrderSorting($query, array $filters): void
    {
        $sortBy = $filters['sort_by'] ?? 'created_at';
        $sortDir = $filters['sort_dir'] ?? 'desc';

        $query->orderBy($sortBy, $sortDir);
    }

    private function orderFilterRules(): array
    {
        return [
            'status' => ['nullable', 'in:pending,processing,shipped,delivered,cancelled'],
            'payment_status' => ['nullable', 'in:pending,paid,failed,refunded'],
            'user_id' => ['nullable', 'integer'],
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
            'sort_by' => ['nullable', 'in:created_at,total,order_number'],
            'sort_dir' => ['nullable', 'in:asc,desc'],
            'trend_days' => ['nullable', 'integer', 'min:7', 'max:90'],
        ];
    }

    private function buildTrendSeries($baseQuery, int $days): array
    {
        $series = [];

        for ($offset = $days - 1; $offset >= 0; $offset--) {
            $date = Carbon::today()->subDays($offset)->toDateString();
            $orders = (clone $baseQuery)->whereDate('created_at', $date)->count();
            $revenue = (float) (clone $baseQuery)->whereDate('created_at', $date)->sum('total');

            $series[] = [
                'date' => $date,
                'orders' => $orders,
                'revenue' => round($revenue, 2),
            ];
        }

        return $series;
    }

    private function csvValue(string $value): string
    {
        $escaped = str_replace('"', '""', $value);

        return '"'.$escaped.'"';
    }

    private function growthPercent(float|int $previous, float|int $current): float
    {
        if ($previous == 0) {
            return $current > 0 ? 100.0 : 0.0;
        }

        return round((($current - $previous) / $previous) * 100, 2);
    }
}