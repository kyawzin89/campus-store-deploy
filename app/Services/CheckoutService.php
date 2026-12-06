<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    public function processCheckout(User $cashier, array $items): Order
    {
        $groupedItems = collect($items)
            ->groupBy('product_id')
            ->map(fn ($rows, $productId) => [
                'product_id' => (int) $productId,
                'quantity' => $rows->sum('quantity'),
            ])
            ->values();

        $order = DB::transaction(function () use ($cashier, $groupedItems) {
            $subtotalAmount = 0;
            $linePayloads = [];

            foreach ($groupedItems as $item) {
                $product = Product::where('id', $item['product_id'])
                    ->lockForUpdate()
                    ->first();

                if (! $product || $product->stock_quantity < $item['quantity']) {
                    $available = $product ? $product->stock_quantity : 0;
                    $name = $product ? $product->name : 'Selected product';

                    throw ValidationException::withMessages([
                        'items' => ["Insufficient stock for {$name}. Available: {$available}, requested: {$item['quantity']}."],
                    ]);
                }

                $unitPrice = (float) $product->price;
                $subtotalAmount += $unitPrice * $item['quantity'];

                $product->decrement('stock_quantity', $item['quantity']);

                $linePayloads[] = [
                    'product_id' => $product->id,
                    'quantity' => $item['quantity'],
                    'unit_price' => $unitPrice,
                ];
            }

            // Business Rule 2: Automatic 5% bulk discount on orders >= 500 THB
            $finalTotal = $subtotalAmount >= 500
                ? round($subtotalAmount * 0.95, 2)
                : round($subtotalAmount, 2);

            $order = Order::create([
                'user_id' => $cashier->id,
                'total_amount' => $finalTotal,
                'status' => 'completed',
            ]);

            foreach ($linePayloads as $payload) {
                $order->items()->create($payload);
            }

            return $order->load(['user:id,name,role', 'items.product']);
        });

        Cache::forget('api.sales.summary');

        return $order;
    }
}
