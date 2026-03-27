<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $cart = $this->resolveUserCart($request)->load('items.product.category');

        return response()->json([
            'cart' => $cart,
            'summary' => $this->buildCartSummary($cart),
        ]);
    }

    public function addItem(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['nullable', 'integer', 'min:1'],
        ]);

        $product = Product::query()->findOrFail($data['product_id']);

        if (! $product->is_active) {
            return response()->json([
                'message' => 'This product is not available.',
            ], 422);
        }

        $cart = $this->resolveUserCart($request);
        $quantityToAdd = (int) ($data['quantity'] ?? 1);

        $item = $cart->items()->where('product_id', $product->id)->first();

        if ($item) {
            $item->quantity += $quantityToAdd;
            $item->save();
        } else {
            $item = $cart->items()->create([
                'product_id' => $product->id,
                'quantity' => $quantityToAdd,
            ]);
        }

        $cart->load('items.product.category');

        return response()->json([
            'message' => 'Item added to cart.',
            'item' => $item,
            'cart' => $cart,
            'summary' => $this->buildCartSummary($cart),
        ], 201);
    }

    public function updateItem(Request $request, int $itemId): JsonResponse
    {
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        $cart = $this->resolveUserCart($request);
        $item = $cart->items()->whereKey($itemId)->first();

        if (! $item) {
            return response()->json([
                'message' => 'Cart item not found.',
            ], 404);
        }

        $item->update([
            'quantity' => $data['quantity'],
        ]);

        $cart->load('items.product.category');

        return response()->json([
            'message' => 'Cart item updated.',
            'cart' => $cart,
            'summary' => $this->buildCartSummary($cart),
        ]);
    }

    public function removeItem(Request $request, int $itemId): JsonResponse
    {
        $cart = $this->resolveUserCart($request);
        $item = $cart->items()->whereKey($itemId)->first();

        if (! $item) {
            return response()->json([
                'message' => 'Cart item not found.',
            ], 404);
        }

        $item->delete();
        $cart->load('items.product.category');

        return response()->json([
            'message' => 'Cart item removed.',
            'cart' => $cart,
            'summary' => $this->buildCartSummary($cart),
        ]);
    }

    public function clear(Request $request): JsonResponse
    {
        $cart = $this->resolveUserCart($request);
        $cart->items()->delete();
        $cart->load('items.product.category');

        return response()->json([
            'message' => 'Cart cleared.',
            'cart' => $cart,
            'summary' => $this->buildCartSummary($cart),
        ]);
    }

    private function resolveUserCart(Request $request): Cart
    {
        return Cart::query()->firstOrCreate([
            'user_id' => $request->user()->id,
        ]);
    }

    private function buildCartSummary(Cart $cart): array
    {
        $subtotal = $cart->items->sum(function ($item): float {
            return (float) $item->quantity * (float) ($item->product?->price ?? 0);
        });

        return [
            'items_count' => $cart->items->sum('quantity'),
            'subtotal' => number_format($subtotal, 2, '.', ''),
        ];
    }
}
