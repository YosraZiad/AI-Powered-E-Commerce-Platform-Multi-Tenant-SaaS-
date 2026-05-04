<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var Tenant $tenant */
        $tenant = app('currentTenant');
        $query = Category::query()->with(['parent', 'children']);

        if ($request->filled('parent_id')) {
            $query->where('parent_id', $request->integer('parent_id'));
        }

        if ($request->filled('search')) {
            $search = $request->string('search');
            $query->where('name', 'like', "%{$search}%");
        }

        $categories = $query->latest()->paginate((int) $request->integer('per_page', 15));

        return response()->json([
            'tenant' => [
                'id' => $tenant->id,
                'subdomain' => $tenant->subdomain,
            ],
            'data' => $categories,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        /** @var Tenant $tenant */
        $tenant = app('currentTenant');
        $category = Category::query()->with(['parent', 'children'])->find($id);

        if (! $category) {
            return response()->json([
                'message' => 'Category not found.',
            ], 404);
        }

        return response()->json([
            'tenant' => [
                'id' => $tenant->id,
                'subdomain' => $tenant->subdomain,
            ],
            'data' => $category,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var Tenant $tenant */
        $tenant = app('currentTenant');

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'sector_type' => ['nullable', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:255'],
            'custom_fields' => ['nullable', 'array'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();
        $data['tenant_id'] = $tenant->id;

        if (! empty($data['parent_id'])) {
            $parentExists = Category::query()->where('id', $data['parent_id'])->exists();

            if (! $parentExists) {
                return response()->json([
                    'message' => 'Selected parent category does not belong to the tenant.',
                ], 422);
            }
        }

        $baseSlug = ! empty($data['slug']) ? Str::slug($data['slug']) : Str::slug($data['name']);
        $slug = $baseSlug;
        $counter = 1;

        while (Category::query()->where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$counter;
            $counter++;
        }

        $data['slug'] = $slug;
        $category = Category::create($data)->load(['parent', 'children']);

        return response()->json([
            'message' => 'Category created successfully.',
            'tenant' => [
                'id' => $tenant->id,
                'subdomain' => $tenant->subdomain,
            ],
            'data' => $category,
        ], 201);
    }
}