<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $orders = Order::query()
            ->where('user_id', $request->user()->id)
            ->with('items')
            ->latest()
            ->paginate($request->integer('per_page', 10));

        return response()->json($orders);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'shipping_address' => ['nullable', 'array'],
        ]);

        $user = $request->user();
        $cart = Cart::query()
            ->where('user_id', $user->id)
            ->with('items.product')
            ->first();

        if (! $cart || $cart->items->isEmpty()) {
            return response()->json([
                'message' => 'Your cart is empty.',
            ], 422);
        }

        $order = DB::transaction(function () use ($cart, $data, $user): Order {
            $total = 0;

            $order = Order::query()->create([
                'user_id' => $user->id,
                'status' => 'placed',
                'total_amount' => 0,
                'shipping_address' => $data['shipping_address'] ?? null,
                'placed_at' => now(),
            ]);

            foreach ($cart->items as $cartItem) {
                $product = $cartItem->product;

                if (! $product) {
                    continue;
                }

                $unitPrice = (float) $product->price;
                $lineTotal = $unitPrice * $cartItem->quantity;
                $total += $lineTotal;

                $order->items()->create([
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'unit_price' => $unitPrice,
                    'quantity' => $cartItem->quantity,
                    'total_price' => $lineTotal,
                ]);
            }

            $order->update([
                'total_amount' => $total,
            ]);

            $cart->items()->delete();

            return $order;
        });

        return response()->json([
            'message' => 'Order placed successfully.',
            'order' => $order->load('items'),
        ], 201);
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        if ((int) $order->user_id !== (int) $request->user()->id) {
            return response()->json([
                'message' => 'Order not found.',
            ], 404);
        }

        return response()->json([
            'order' => $order->load('items.product'),
        ]);
    }
}
