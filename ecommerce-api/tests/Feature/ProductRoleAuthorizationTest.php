<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductRoleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_cannot_create_product(): void
    {
        $tenant = $this->createTenant('tenant-a', 'fashion');
        $customer = $this->createUser($tenant, 'customer@example.com', 'customer');
        $token = $customer->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-a',
            'Authorization' => 'Bearer '.$token,
        ])->postJson('/api/products', [
            'name' => 'Denied Product',
            'price' => 99,
        ]);

        $response->assertStatus(403)
            ->assertJson([
                'message' => 'You are not allowed to perform this action.',
            ]);
    }

    public function test_admin_can_create_product(): void
    {
        $tenant = $this->createTenant('tenant-a', 'fashion');
        $admin = $this->createUser($tenant, 'admin@example.com', 'admin');
        $token = $admin->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-a',
            'Authorization' => 'Bearer '.$token,
        ])->postJson('/api/products', [
            'name' => 'Allowed Product',
            'price' => 150,
            'stock' => 3,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Allowed Product');

        $this->assertDatabaseHas('products', [
            'tenant_id' => $tenant->id,
            'name' => 'Allowed Product',
            'price' => 150,
        ]);
    }

    public function test_admin_can_sort_products_by_price_ascending(): void
    {
        $tenant = $this->createTenant('tenant-a', 'fashion');
        $admin = $this->createUser($tenant, 'admin-sort@example.com', 'admin');
        $token = $admin->createToken('test-token')->plainTextToken;

        Product::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenant->id,
            'category_id' => null,
            'name' => 'Premium',
            'slug' => 'premium',
            'description' => null,
            'price' => 300,
            'stock' => 10,
            'images' => null,
            'custom_fields' => null,
            'status' => 'active',
        ]);

        Product::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenant->id,
            'category_id' => null,
            'name' => 'Starter',
            'slug' => 'starter',
            'description' => null,
            'price' => 50,
            'stock' => 10,
            'images' => null,
            'custom_fields' => null,
            'status' => 'active',
        ]);

        $response = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-a',
            'Authorization' => 'Bearer '.$token,
        ])->getJson('/api/products?sort_by=price&sort_dir=asc');

        $response->assertOk()
            ->assertJsonPath('data.data.0.name', 'Starter')
            ->assertJsonPath('data.data.1.name', 'Premium');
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

    private function createUser(Tenant $tenant, string $email, string $role): User
    {
        return User::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenant->id,
            'name' => 'User',
            'email' => $email,
            'password' => 'password',
            'role' => $role,
        ]);
    }
}