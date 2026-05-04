<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryApiTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_requires_tenant_header(): void
    {
        $response = $this->getJson('/api/categories');

        $response->assertStatus(400)
            ->assertJson([
                'message' => 'Tenant not resolved. Provide X-Tenant-Id or X-Tenant-Subdomain header.',
            ]);
    }

    public function test_it_lists_categories_for_current_tenant_only(): void
    {
        $tenantA = $this->createTenant('tenant-a', 'fashion');
        $tenantB = $this->createTenant('tenant-b', 'electronics');

        Category::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenantA->id,
            'name' => 'A Category',
            'slug' => 'a-category',
        ]);

        Category::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenantB->id,
            'name' => 'B Category',
            'slug' => 'b-category',
        ]);

        $response = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-a',
        ])->getJson('/api/categories');

        $response->assertOk()
            ->assertJsonPath('tenant.id', $tenantA->id)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.name', 'A Category');
    }

    public function test_it_creates_category_inside_current_tenant(): void
    {
        $tenantA = $this->createTenant('tenant-a', 'fashion');
        $admin = $this->createUser($tenantA, 'admin@example.com', 'admin');
        $token = $admin->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-a',
            'Authorization' => 'Bearer '.$token,
        ])->postJson('/api/categories', [
            'name' => 'Shoes',
        ]);

        $response->assertCreated()
            ->assertJsonPath('tenant.id', $tenantA->id)
            ->assertJsonPath('data.name', 'Shoes');

        $this->assertDatabaseHas('categories', [
            'tenant_id' => $tenantA->id,
            'name' => 'Shoes',
            'slug' => 'shoes',
        ]);
    }

    public function test_customer_cannot_create_category(): void
    {
        $tenantA = $this->createTenant('tenant-a', 'fashion');
        $customer = $this->createUser($tenantA, 'customer@example.com', 'customer');
        $token = $customer->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-a',
            'Authorization' => 'Bearer '.$token,
        ])->postJson('/api/categories', [
            'name' => 'Blocked Category',
        ]);

        $response->assertStatus(403)
            ->assertJson([
                'message' => 'You are not allowed to perform this action.',
            ]);
    }

    public function test_it_can_search_categories_with_pagination(): void
    {
        $tenantA = $this->createTenant('tenant-a', 'fashion');
        $tenantB = $this->createTenant('tenant-b', 'electronics');

        Category::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenantA->id,
            'name' => 'Shoes One',
            'slug' => 'shoes-one',
        ]);

        Category::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenantA->id,
            'name' => 'Shoes Two',
            'slug' => 'shoes-two',
        ]);

        Category::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenantB->id,
            'name' => 'Shoes Tenant B',
            'slug' => 'shoes-tenant-b',
        ]);

        $response = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-a',
        ])->getJson('/api/categories?search=shoes&per_page=1');

        $response->assertOk()
            ->assertJsonPath('tenant.id', $tenantA->id)
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.per_page', 1);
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