<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use Illuminate\Http\JsonResponse;

class TenantController extends Controller
{
    public function current(): JsonResponse
    {
        /** @var Tenant $tenant */
        $tenant = app('currentTenant');

        return response()->json([
            'data' => $tenant,
        ]);
    }
}