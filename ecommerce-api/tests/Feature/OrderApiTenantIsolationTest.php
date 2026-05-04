<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class OrderApiTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_order_from_cart_and_clears_cart(): void
    {
        $tenantA = $this->createTenant('tenant-a', 'fashion');
        $userA = $this->createUser($tenantA, 'order-a@example.com');
        $productA = $this->createProduct($tenantA, 'item-a', 'Item A', 50);
        $token = $userA->createToken('test-token')->plainTextToken;

        $cart = Cart::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenantA->id,
            'user_id' => $userA->id,
            'total' => 100,
        ]);

        $cart->items()->create([
            'product_id' => $productA->id,
            'quantity' => 2,
            'price' => 50,
        ]);

        $response = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-a',
            'Authorization' => 'Bearer '.$token,
        ])->postJson('/api/orders/checkout', [
            'shipping_address' => [
                'country' => 'EG',
                'city' => 'Cairo',
                'street' => 'Street 1',
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.total', '100.00')
            ->assertJsonPath('data.items.0.quantity', 2)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.payment_status', 'pending');

        $this->assertDatabaseCount('order_items', 1);
        $this->assertDatabaseHas('carts', [
            'id' => $cart->id,
            'total' => 0,
        ]);
        $this->assertDatabaseCount('cart_items', 0);
    }

    public function test_it_lists_orders_for_current_tenant_only(): void
    {
        $tenantA = $this->createTenant('tenant-a', 'fashion');
        $tenantB = $this->createTenant('tenant-b', 'electronics');

        $userA = $this->createUser($tenantA, 'order-a@example.com');
        $userB = $this->createUser($tenantB, 'order-b@example.com');

        $this->createOrder($tenantA, $userA, 'ORD-A1');
        $this->createOrder($tenantB, $userB, 'ORD-B1');

        $token = $userA->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-a',
            'Authorization' => 'Bearer '.$token,
        ])->getJson('/api/orders');

        $response->assertOk()
            ->assertJsonPath('tenant.subdomain', 'tenant-a')
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.user_id', $userA->id);
    }

    public function test_customer_cannot_view_another_users_order_in_same_tenant(): void
    {
        $tenantA = $this->createTenant('tenant-a', 'fashion');
        $userA = $this->createUser($tenantA, 'order-a@example.com');
        $userB = $this->createUser($tenantA, 'order-b@example.com');

        $this->createOrder($tenantA, $userB, 'ORD-B2');
        $orderId = \App\Models\Order::withoutGlobalScope('tenant')->where('order_number', 'ORD-B2')->value('id');

        $token = $userA->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-a',
            'Authorization' => 'Bearer '.$token,
        ])->getJson('/api/orders/'.$orderId);

        $response->assertStatus(404);
    }

    public function test_admin_can_update_order_status_and_payment_status(): void
    {
        $tenantA = $this->createTenant('tenant-a', 'fashion');
        $admin = User::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenantA->id,
            'name' => 'Admin',
            'email' => 'admin-order@example.com',
            'password' => 'password',
            'role' => 'admin',
        ]);
        $customer = $this->createUser($tenantA, 'customer-order@example.com');
        $this->createOrder($tenantA, $customer, 'ORD-A-ADMIN');
        $orderId = \App\Models\Order::withoutGlobalScope('tenant')->where('order_number', 'ORD-A-ADMIN')->value('id');
        $token = $admin->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-a',
            'Authorization' => 'Bearer '.$token,
        ])->patchJson('/api/orders/'.$orderId.'/status', [
            'status' => 'shipped',
            'payment_status' => 'paid',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.status', 'shipped')
            ->assertJsonPath('data.payment_status', 'paid');

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'status' => 'shipped',
            'payment_status' => 'paid',
        ]);
    }

    public function test_customer_cannot_update_order_status(): void
    {
        $tenantA = $this->createTenant('tenant-a', 'fashion');
        $customer = $this->createUser($tenantA, 'customer-order@example.com');
        $this->createOrder($tenantA, $customer, 'ORD-A-CUSTOMER');
        $orderId = \App\Models\Order::withoutGlobalScope('tenant')->where('order_number', 'ORD-A-CUSTOMER')->value('id');
        $token = $customer->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-a',
            'Authorization' => 'Bearer '.$token,
        ])->patchJson('/api/orders/'.$orderId.'/status', [
            'status' => 'shipped',
        ]);

        $response->assertStatus(403);
    }

    public function test_admin_can_filter_orders_by_payment_status(): void
    {
        $tenantA = $this->createTenant('tenant-a', 'fashion');
        $admin = User::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenantA->id,
            'name' => 'Admin',
            'email' => 'admin-filter@example.com',
            'password' => 'password',
            'role' => 'admin',
        ]);
        $customer = $this->createUser($tenantA, 'customer-filter@example.com');

        $this->createOrder($tenantA, $customer, 'ORD-PAID-1');
        $this->createOrder($tenantA, $customer, 'ORD-PENDING-1');

        \App\Models\Order::withoutGlobalScope('tenant')
            ->where('order_number', 'ORD-PAID-1')
            ->update(['payment_status' => 'paid']);

        $token = $admin->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-a',
            'Authorization' => 'Bearer '.$token,
        ])->getJson('/api/orders?payment_status=paid');

        $response->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.payment_status', 'paid')
            ->assertJsonPath('data.data.0.order_number', 'ORD-PAID-1');
    }

    public function test_admin_can_filter_orders_by_date_range(): void
    {
        $tenantA = $this->createTenant('tenant-a', 'fashion');
        $admin = User::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenantA->id,
            'name' => 'Admin',
            'email' => 'admin-date-filter@example.com',
            'password' => 'password',
            'role' => 'admin',
        ]);
        $customer = $this->createUser($tenantA, 'customer-date-filter@example.com');

        $this->createOrder($tenantA, $customer, 'ORD-DATE-OLD');
        $this->createOrder($tenantA, $customer, 'ORD-DATE-NEW');

        \App\Models\Order::withoutGlobalScope('tenant')->where('order_number', 'ORD-DATE-OLD')->update([
            'created_at' => '2026-01-01 10:00:00',
            'updated_at' => '2026-01-01 10:00:00',
        ]);
        \App\Models\Order::withoutGlobalScope('tenant')->where('order_number', 'ORD-DATE-NEW')->update([
            'created_at' => '2026-03-01 10:00:00',
            'updated_at' => '2026-03-01 10:00:00',
        ]);

        $token = $admin->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-a',
            'Authorization' => 'Bearer '.$token,
        ])->getJson('/api/orders?from_date=2026-02-01&to_date=2026-03-15');

        $response->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.order_number', 'ORD-DATE-NEW');
    }

    public function test_admin_can_export_filtered_orders_csv(): void
    {
        $tenantA = $this->createTenant('tenant-a', 'fashion');
        $admin = User::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenantA->id,
            'name' => 'Admin',
            'email' => 'admin-export@example.com',
            'password' => 'password',
            'role' => 'admin',
        ]);
        $customer = $this->createUser($tenantA, 'customer-export@example.com');

        $this->createOrder($tenantA, $customer, 'ORD-CSV-PAID');
        $this->createOrder($tenantA, $customer, 'ORD-CSV-PENDING');

        \App\Models\Order::withoutGlobalScope('tenant')
            ->where('order_number', 'ORD-CSV-PAID')
            ->update(['payment_status' => 'paid']);

        $token = $admin->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-a',
            'Authorization' => 'Bearer '.$token,
        ])->get('/api/orders/export?payment_status=paid');

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $response->assertSee('ORD-CSV-PAID');
        $response->assertDontSee('ORD-CSV-PENDING');
    }

    public function test_admin_can_sort_orders_by_total_ascending(): void
    {
        $tenantA = $this->createTenant('tenant-a', 'fashion');
        $admin = User::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenantA->id,
            'name' => 'Admin',
            'email' => 'admin-sort-orders@example.com',
            'password' => 'password',
            'role' => 'admin',
        ]);
        $customer = $this->createUser($tenantA, 'customer-sort-orders@example.com');

        $this->createOrder($tenantA, $customer, 'ORD-SORT-HIGH');
        $this->createOrder($tenantA, $customer, 'ORD-SORT-LOW');

        \App\Models\Order::withoutGlobalScope('tenant')->where('order_number', 'ORD-SORT-HIGH')->update(['total' => 500]);
        \App\Models\Order::withoutGlobalScope('tenant')->where('order_number', 'ORD-SORT-LOW')->update(['total' => 50]);

        $token = $admin->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-a',
            'Authorization' => 'Bearer '.$token,
        ])->getJson('/api/orders?sort_by=total&sort_dir=asc');

        $response->assertOk()
            ->assertJsonPath('data.data.0.order_number', 'ORD-SORT-LOW')
            ->assertJsonPath('data.data.1.order_number', 'ORD-SORT-HIGH');
    }

    public function test_admin_can_get_filtered_orders_summary(): void
    {
        $tenantA = $this->createTenant('tenant-a', 'fashion');
        $admin = User::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenantA->id,
            'name' => 'Admin',
            'email' => 'admin-summary@example.com',
            'password' => 'password',
            'role' => 'admin',
        ]);
        $customer = $this->createUser($tenantA, 'customer-summary@example.com');

        $this->createOrder($tenantA, $customer, 'ORD-SUM-PAID');
        $this->createOrder($tenantA, $customer, 'ORD-SUM-PENDING');

        \App\Models\Order::withoutGlobalScope('tenant')->where('order_number', 'ORD-SUM-PAID')->update([
            'payment_status' => 'paid',
            'total' => 120,
        ]);
        \App\Models\Order::withoutGlobalScope('tenant')->where('order_number', 'ORD-SUM-PENDING')->update([
            'payment_status' => 'pending',
            'total' => 30,
        ]);

        $token = $admin->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-a',
            'Authorization' => 'Bearer '.$token,
        ])->getJson('/api/orders/summary?payment_status=paid');

        $response->assertOk()
            ->assertJsonPath('data.total_orders', 1)
            ->assertJsonPath('data.total_revenue', 120)
            ->assertJsonPath('data.avg_order_value', 120)
            ->assertJsonPath('data.unique_customers', 1);
    }

    public function test_summary_contains_kpis_and_trend_series(): void
    {
        $tenantA = $this->createTenant('tenant-a', 'fashion');
        $admin = User::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenantA->id,
            'name' => 'Admin',
            'email' => 'admin-trend@example.com',
            'password' => 'password',
            'role' => 'admin',
        ]);
        $customer = $this->createUser($tenantA, 'customer-trend@example.com');

        $this->createOrder($tenantA, $customer, 'ORD-TREND-TODAY');
        $this->createOrder($tenantA, $customer, 'ORD-TREND-WEEK');
        $this->createOrder($tenantA, $customer, 'ORD-TREND-OLD');

        \App\Models\Order::withoutGlobalScope('tenant')->where('order_number', 'ORD-TREND-TODAY')->update([
            'total' => 100,
            'created_at' => Carbon::today()->setTime(10, 0, 0),
            'updated_at' => Carbon::today()->setTime(10, 0, 0),
        ]);

        \App\Models\Order::withoutGlobalScope('tenant')->where('order_number', 'ORD-TREND-WEEK')->update([
            'total' => 60,
            'created_at' => Carbon::today()->subDays(3)->setTime(10, 0, 0),
            'updated_at' => Carbon::today()->subDays(3)->setTime(10, 0, 0),
        ]);

        \App\Models\Order::withoutGlobalScope('tenant')->where('order_number', 'ORD-TREND-OLD')->update([
            'total' => 40,
            'created_at' => Carbon::today()->subDays(40)->setTime(10, 0, 0),
            'updated_at' => Carbon::today()->subDays(40)->setTime(10, 0, 0),
        ]);

        $token = $admin->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-a',
            'Authorization' => 'Bearer '.$token,
        ])->getJson('/api/orders/summary?trend_days=10');

        $response->assertOk()
            ->assertJsonPath('data.kpis.today.orders', 1)
            ->assertJsonPath('data.kpis.today.revenue', 100)
            ->assertJsonPath('data.kpis.last_7_days.orders', 2)
            ->assertJsonPath('data.kpis.last_7_days.revenue', 160)
            ->assertJsonPath('data.kpis.last_30_days.orders', 2)
            ->assertJsonPath('data.kpis.last_30_days.revenue', 160)
            ->assertJsonPath('data.period_comparison.last_7_days.orders_growth_pct', 100)
            ->assertJsonPath('data.period_comparison.last_7_days.revenue_growth_pct', 100)
            ->assertJsonPath('data.period_comparison.last_30_days.orders_growth_pct', 100)
            ->assertJsonPath('data.period_comparison.last_30_days.revenue_growth_pct', 300)
            ->assertJsonPath('data.trend.days', 10)
            ->assertJsonCount(10, 'data.trend.series');
    }

    private function createTenant(string $subdomain, string $sectorType): Tenant
    {
        return Tenant::create([
            'name' => strtoupper($subdomain),
            'subdomain' => $subdomain,
            'domain' => null,
            'sector_type' => $sectorType,
            'plan' => 'basic',
            'status' => 'active',
        ]);
    }

    private function createUser(Tenant $tenant, string $email): User
    {
        return User::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenant->id,
            'name' => 'Customer',
            'email' => $email,
            'password' => 'password',
            'role' => 'customer',
        ]);
    }

    private function createProduct(Tenant $tenant, string $slug, string $name, int $price): Product
    {
        return Product::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenant->id,
            'category_id' => null,
            'name' => $name,
            'slug' => $slug,
            'description' => null,
            'price' => $price,
            'stock' => 10,
            'images' => null,
            'custom_fields' => null,
            'status' => 'active',
        ]);
    }

    private function createOrder(Tenant $tenant, User $user, string $orderNumber): void
    {
        \App\Models\Order::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'order_number' => $orderNumber,
            'total' => 20,
            'status' => 'pending',
            'payment_status' => 'pending',
            'shipping_address' => ['country' => 'EG'],
        ]);
    }
}