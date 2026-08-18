<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class OrderService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly TransactionalNotifier $notifier,
    ) {}

    /**
     * Cancels an order: transitions state, marks any pending payment as
     * failed and releases the reserved stock back to the variants.
     */
    public function cancel(Order $order, ?Request $request = null, string $reason = 'owner_cancelled'): Order
    {
        $notification = null;

        DB::transaction(function () use ($order, $request, $reason, &$notification): void {
            if (! $order->status->canTransitionTo(OrderStatus::Cancelled)) {
                throw ValidationException::withMessages([
                    'status' => ['Order cannot be cancelled in its current state.'],
                ]);
            }

            $order->loadMissing('items');

            foreach ($order->items as $item) {
                $variant = ProductVariant::withoutGlobalScopes()
                    ->where('tenant_id', $order->tenant_id)
                    ->where('id', $item->variant_id)
                    ->first();

                if ($variant === null) {
                    continue;
                }

                $beforeStock = ['stock_quantity' => $variant->stock_quantity];
                $variant->increment('stock_quantity', $item->quantity);
                $variant->refresh();

                $this->audit->log(
                    'stock.increased',
                    ProductVariant::class,
                    $variant->id,
                    $beforeStock,
                    ['stock_quantity' => $variant->stock_quantity],
                    $request,
                );
            }

            $payment = $order->payment()->first();

            if ($payment !== null && $payment->status === PaymentStatus::Pending) {
                $payment->update([
                    'status' => PaymentStatus::Failed,
                    'failed_at' => now(),
                ]);
            }

            $before = ['status' => $order->status->value];
            $order->forceFill([
                'status' => OrderStatus::Cancelled,
                'cancelled_at' => now(),
            ])->save();

            $order->recordStateHistory('order.cancelled', OrderStatus::from($before['status']), [
                'reason' => $reason,
            ]);

            $this->audit->log(
                'order.cancelled',
                Order::class,
                $order->id,
                $before,
                ['status' => $order->status->value, 'cancelled_at' => $order->cancelled_at?->toIso8601String()],
                $request,
            );

            $notification = $this->notifier->record(
                type: 'order.cancelled',
                tenantId: $order->tenant_id,
                orderId: $order->id,
                payload: [
                    'order_id' => $order->id,
                    'status' => $order->status->value,
                    'cancelled_at' => $order->cancelled_at?->toIso8601String(),
                    'reason' => $reason,
                ],
            );
        });

        $this->notifier->dispatch($notification);

        return $order->fresh(['items', 'payment']);
    }

    /**
     * Expires pending-payment orders older than the given cutoff. Runs from
     * outside the request lifecycle, so tenant context is set per order.
     */
    public function expirePending(int $olderThanMinutes = 60): int
    {
        $orders = Order::withoutGlobalScopes()
            ->where('status', OrderStatus::PendingPayment->value)
            ->where('updated_at', '<', now()->subMinutes($olderThanMinutes))
            ->get();

        $expired = 0;

        foreach ($orders as $order) {
            $tenant = Tenant::find($order->tenant_id);

            if ($tenant === null) {
                continue;
            }

            $context = app(TenantContext::class);
            $context->set($tenant);

            try {
                $this->cancel($order, null, 'payment_expired');
                $expired++;
            } catch (Throwable $e) {
                Log::warning('Order expiry failed.', [
                    'order_id' => $order->id,
                    'reason' => $e->getMessage(),
                ]);
            } finally {
                $context->clear();
            }
        }

        return $expired;
    }
}
