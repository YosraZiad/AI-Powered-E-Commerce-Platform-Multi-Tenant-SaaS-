<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CartApiTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_requires_tenant_header_for_cart_endpoint(): void
    {
        $tenantA = $this->createTenant('tenant-a', 'fashion');
        $userA = $this->createUser($tenantA, 'customer-a@example.com');
        $token = $userA->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
        ])->getJson('/api/carts/me');

        $response->assertStatus(400);
    }

    public function test_it_adds_and_updates_and_removes_cart_items_for_current_tenant(): void
    {
        $tenantA = $this->createTenant('tenant-a', 'fashion');
        $userA = $this->createUser($tenantA, 'customer-a@example.com');
        $productA = $this->createProduct($tenantA, 'shoe-a', 'Shoe A', 100);
        $token = $userA->createToken('test-token')->plainTextToken;

        $createResponse = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-a',
            'Authorization' => 'Bearer '.$token,
        ])->postJson('/api/carts/me/items', [
            'product_id' => $productA->id,
            'quantity' => 2,
        ]);

        $createResponse->assertCreated()
            ->assertJsonPath('data.total', '200.00')
            ->assertJsonPath('data.items.0.quantity', 2);

        $cartId = $createResponse->json('data.id');
        $itemId = $createResponse->json('data.items.0.id');

        $updateResponse = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-a',
            'Authorization' => 'Bearer '.$token,
        ])->patchJson('/api/carts/me/items/'.$itemId, [
            'quantity' => 3,
        ]);

        $updateResponse->assertOk()
            ->assertJsonPath('data.total', '300.00')
            ->assertJsonPath('data.items.0.quantity', 3);

        $deleteResponse = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-a',
            'Authorization' => 'Bearer '.$token,
        ])->deleteJson('/api/carts/me/items/'.$itemId);

        $deleteResponse->assertOk()
            ->assertJsonPath('data.total', '0.00')
            ->assertJsonCount(0, 'data.items');

        $this->assertDatabaseHas('carts', [
            'id' => $cartId,
            'tenant_id' => $tenantA->id,
            'user_id' => $userA->id,
            'total' => 0,
        ]);
    }

    public function test_it_blocks_adding_product_from_another_tenant(): void
    {
        $tenantA = $this->createTenant('tenant-a', 'fashion');
        $tenantB = $this->createTenant('tenant-b', 'electronics');

        $userA = $this->createUser($tenantA, 'customer-a@example.com');
        $productB = $this->createProduct($tenantB, 'phone-b', 'Phone B', 250);
        $token = $userA->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-a',
            'Authorization' => 'Bearer '.$token,
        ])->postJson('/api/carts/me/items', [
            'product_id' => $productB->id,
            'quantity' => 1,
        ]);

        $response->assertStatus(404)
            ->assertJson([
                'message' => 'Product not found for the current tenant.',
            ]);

        $this->assertDatabaseCount('carts', 0);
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
}