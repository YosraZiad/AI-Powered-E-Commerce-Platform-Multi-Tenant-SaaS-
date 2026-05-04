<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->resolveTenant($request);

        if (! $tenant) {
            return new JsonResponse([
                'message' => 'Tenant not resolved. Provide X-Tenant-Id or X-Tenant-Subdomain header.',
            ], 400);
        }

        app()->instance('currentTenant', $tenant);
        $request->attributes->set('currentTenant', $tenant);

        return $next($request);
    }

    private function resolveTenant(Request $request): ?Tenant
    {
        $tenantId = $request->header('X-Tenant-Id');
        if ($tenantId) {
            return Tenant::query()->whereKey((int) $tenantId)->first();
        }

        $tenantSubdomain = $request->header('X-Tenant-Subdomain');
        if ($tenantSubdomain) {
            return Tenant::query()->where('subdomain', $tenantSubdomain)->first();
        }

        $host = $request->getHost();
        $parts = explode('.', $host);
        if (count($parts) > 2) {
            return Tenant::query()->where('subdomain', $parts[0])->first();
        }

        return null;
    }
}