<?php

namespace App\Services;

use App\DTO\CreateOrderDTO;
use App\Enums\OrderStatus;
use App\Events\OrderStatusChanged;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\InvalidStatusTransitionException;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class OrderService
{
    public function createOrder(CreateOrderDTO $dto): Order
    {
        return DB::transaction(function () use ($dto) {
            $productIds = array_column($dto->items, 'product_id');

            // Lock rows for update to prevent race conditions
            $products = Product::lockForUpdate()
                ->findMany($productIds)
                ->keyBy('id');

            $orderItems = [];
            $totalAmount = 0;

            foreach ($dto->items as $item) {
                $productId = $item['product_id'];
                $quantity  = $item['quantity'];

                /** @var Product $product */
                $product = $products->get($productId);

                if (! $product) {
                    throw new \InvalidArgumentException("Product with id={$productId} not found.");
                }

                if (! $product->isInStock($quantity)) {
                    throw new InsufficientStockException($product->name, $quantity, $product->stock_quantity);
                }

                $unitPrice  = $product->price;
                $totalPrice = $unitPrice * $quantity;
                $totalAmount += $totalPrice;

                $orderItems[] = [
                    'product_id'  => $productId,
                    'quantity'    => $quantity,
                    'unit_price'  => $unitPrice,
                    'total_price' => $totalPrice,
                ];

                // Atomically deduct stock
                $product->decrement('stock_quantity', $quantity);
            }

            /** @var Order $order */
            $order = Order::create([
                'customer_id'  => $dto->customerId,
                'status'       => OrderStatus::New,
                'total_amount' => $totalAmount,
            ]);

            $order->items()->createMany($orderItems);

            return $order->load(['items.product', 'customer']);
        });
    }

    public function changeStatus(Order $order, OrderStatus $newStatus): Order
    {
        if (! $order->canTransitionTo($newStatus)) {
            throw new InvalidStatusTransitionException(
                $order->status->value,
                $newStatus->value,
            );
        }

        $attributes = ['status' => $newStatus];

        if ($newStatus === OrderStatus::Confirmed) {
            $attributes['confirmed_at'] = now();
        } elseif ($newStatus === OrderStatus::Shipped) {
            $attributes['shipped_at'] = now();
        }

        $order->update($attributes);
        $order->refresh();

        event(new OrderStatusChanged($order, $newStatus));

        return $order;
    }
}
