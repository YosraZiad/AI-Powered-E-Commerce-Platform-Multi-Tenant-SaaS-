<?php

namespace Tests\Feature;

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantCurrentEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_current_tenant_data(): void
    {
        Tenant::create([
            'name' => 'Tenant A',
            'subdomain' => 'tenant-a',
            'domain' => null,
            'sector_type' => 'fashion',
            'plan' => 'basic',
            'status' => 'active',
        ]);

        $response = $this->withHeaders([
            'X-Tenant-Subdomain' => 'tenant-a',
        ])->getJson('/api/tenant/current');

        $response->assertOk()
            ->assertJsonPath('data.subdomain', 'tenant-a')
            ->assertJsonPath('data.name', 'Tenant A');
    }
}