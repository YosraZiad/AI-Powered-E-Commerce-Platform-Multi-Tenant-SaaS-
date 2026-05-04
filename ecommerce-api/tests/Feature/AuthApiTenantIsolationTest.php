<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthApiTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_registers_and_returns_token_for_current_tenant(): void
    {
        $tenantA = $this->createTenant('tenant-a', 'fashion');

        $response = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-a',
        ])->postJson('/api/auth/register', [
            'name' => 'User A',
            'email' => 'user@example.com',
            'password' => 'secret123',
        ]);

        $response->assertCreated()
            ->assertJsonPath('tenant.id', $tenantA->id)
            ->assertJsonPath('data.user.email', 'user@example.com');

        $this->assertNotEmpty($response->json('data.token'));
        $this->assertDatabaseHas('users', [
            'tenant_id' => $tenantA->id,
            'email' => 'user@example.com',
        ]);
    }

    public function test_it_blocks_cross_tenant_login_for_same_email(): void
    {
        $tenantA = $this->createTenant('tenant-a', 'fashion');
        $tenantB = $this->createTenant('tenant-b', 'electronics');

        User::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenantA->id,
            'name' => 'User A',
            'email' => 'same@example.com',
            'password' => 'secret123',
            'role' => 'customer',
        ]);

        User::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenantB->id,
            'name' => 'User B',
            'email' => 'same@example.com',
            'password' => 'secret456',
            'role' => 'customer',
        ]);

        $response = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-b',
        ])->postJson('/api/auth/login', [
            'email' => 'same@example.com',
            'password' => 'secret123',
        ]);

        $response->assertStatus(401)
            ->assertJson([
                'message' => 'Invalid credentials.',
            ]);
    }

    public function test_it_returns_me_and_logs_out_with_sanctum_token(): void
    {
        $tenantA = $this->createTenant('tenant-a', 'fashion');
        $user = User::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenantA->id,
            'name' => 'User A',
            'email' => 'auth@example.com',
            'password' => 'secret123',
            'role' => 'customer',
        ]);

        $token = $user->createToken('test-token')->plainTextToken;

        $meResponse = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-a',
            'Authorization' => 'Bearer '.$token,
        ])->getJson('/api/auth/me');

        $meResponse->assertOk()
            ->assertJsonPath('data.user.email', 'auth@example.com')
            ->assertJsonPath('tenant.id', $tenantA->id);

        $logoutResponse = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-a',
            'Authorization' => 'Bearer '.$token,
        ])->postJson('/api/auth/logout');

        $logoutResponse->assertOk()
            ->assertJson([
                'message' => 'Logged out successfully.',
            ]);

        $this->assertDatabaseCount('personal_access_tokens', 0);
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
}