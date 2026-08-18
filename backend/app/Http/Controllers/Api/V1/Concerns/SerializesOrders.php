<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Models\Order;
use App\Models\OrderItem;

trait SerializesOrders
{
    private function serializeOrder(Order $order): array
    {
        return [
            'id' => $order->id,
            'status' => $order->status->value,
            'total_amount' => $order->total_amount,
            'shipping_fee' => $order->shipping_fee,
            'shipping_method' => $order->shipping_method,
            'currency' => $order->currency,
            'customer_name' => $order->customer_name,
            'customer_email' => $order->customer_email,
            'shipping_address' => $order->shipping_address,
            'notes' => $order->notes,
            'items' => $order->items->map(fn (OrderItem $item): array => [
                'id' => $item->id,
                'variant_id' => $item->variant_id,
                'sku' => $item->sku,
                'name' => $item->name,
                'price' => $item->price,
                'quantity' => $item->quantity,
                'total_amount' => $item->total_amount,
            ])->values(),
            'payment' => $order->payment ? [
                'id' => $order->payment->id,
                'status' => $order->payment->status->value,
                'amount' => $order->payment->amount,
                'provider_payment_id' => $order->payment->provider_payment_id,
            ] : null,
            'cancelled_at' => $order->cancelled_at?->toIso8601String(),
            'paid_at' => $order->paid_at?->toIso8601String(),
            'created_at' => $order->created_at?->toIso8601String(),
            'updated_at' => $order->updated_at?->toIso8601String(),
        ];
    }
}
