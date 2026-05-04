<?php

namespace App\Http\Controllers;

use App\Models\Cart;
use App\Models\Product;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class CartController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        /** @var Tenant $tenant */
        $tenant = app('currentTenant');

        $user = $request->user();

        $cart = Cart::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['total' => 0]
        );

        $this->recalculateTotal($cart);

        $cart->load(['items.product', 'user']);

        return response()->json([
            'tenant' => [
                'id' => $tenant->id,
                'subdomain' => $tenant->subdomain,
            ],
            'data' => $cart,
        ]);
    }

    public function addItem(Request $request): JsonResponse
    {
        /** @var Tenant $tenant */
        $tenant = app('currentTenant');

        $validator = Validator::make($request->all(), [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = $request->user();

        $data = $validator->validated();
        $product = Product::query()->find($data['product_id']);
        if (! $product) {
            return response()->json([
                'message' => 'Product not found for the current tenant.',
            ], 404);
        }

        $cart = Cart::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['total' => 0]
        );

        $item = $cart->items()->where('product_id', $product->id)->first();
        if ($item) {
            $item->update([
                'quantity' => $item->quantity + (int) $data['quantity'],
                'price' => $product->price,
            ]);
        } else {
            $cart->items()->create([
                'product_id' => $product->id,
                'quantity' => (int) $data['quantity'],
                'price' => $product->price,
            ]);
        }

        $this->recalculateTotal($cart);
        $cart->load(['items.product', 'user']);

        return response()->json([
            'message' => 'Item added to cart successfully.',
            'tenant' => [
                'id' => $tenant->id,
                'subdomain' => $tenant->subdomain,
            ],
            'data' => $cart,
        ], 201);
    }

    public function updateItem(Request $request, int $itemId): JsonResponse
    {
        /** @var Tenant $tenant */
        $tenant = app('currentTenant');

        $validator = Validator::make($request->all(), [
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = $request->user();

        $cart = Cart::query()->where('user_id', $user->id)->first();
        if (! $cart) {
            return response()->json(['message' => 'Cart not found.'], 404);
        }

        $item = $cart->items()->whereKey($itemId)->first();
        if (! $item) {
            return response()->json(['message' => 'Cart item not found.'], 404);
        }

        $item->update(['quantity' => (int) $validator->validated()['quantity']]);

        $this->recalculateTotal($cart);
        $cart->load(['items.product', 'user']);

        return response()->json([
            'message' => 'Cart item updated successfully.',
            'tenant' => [
                'id' => $tenant->id,
                'subdomain' => $tenant->subdomain,
            ],
            'data' => $cart,
        ]);
    }

    public function removeItem(Request $request, int $itemId): JsonResponse
    {
        /** @var Tenant $tenant */
        $tenant = app('currentTenant');

        $user = $request->user();

        $cart = Cart::query()->where('user_id', $user->id)->first();
        if (! $cart) {
            return response()->json(['message' => 'Cart not found.'], 404);
        }

        $item = $cart->items()->whereKey($itemId)->first();
        if (! $item) {
            return response()->json(['message' => 'Cart item not found.'], 404);
        }

        $item->delete();
        $this->recalculateTotal($cart);
        $cart->load(['items.product', 'user']);

        return response()->json([
            'message' => 'Cart item removed successfully.',
            'tenant' => [
                'id' => $tenant->id,
                'subdomain' => $tenant->subdomain,
            ],
            'data' => $cart,
        ]);
    }

    private function recalculateTotal(Cart $cart): void
    {
        $total = (float) $cart->items()->get()->sum(function ($item) {
            return $item->price * $item->quantity;
        });

        $cart->update(['total' => $total]);
    }
}