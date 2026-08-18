<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use InvalidArgumentException;

class Order extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'user_id',
        'status',
        'total_amount',
        'currency',
        'shipping_fee',
        'shipping_method',
        'idempotency_key',
        'customer_name',
        'customer_email',
        'shipping_address',
        'notes',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'shipping_address' => 'array',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }

    public function transitionTo(OrderStatus $target): void
    {
        if (! $this->status->canTransitionTo($target)) {
            throw new InvalidArgumentException(
                "Order cannot transition from {$this->status->value} to {$target->value}."
            );
        }

        $this->status = $target;
    }

    public function recordStateHistory(string $event, ?OrderStatus $from, ?array $meta = null): void
    {
        OrderStateHistory::create([
            'tenant_id' => $this->tenant_id,
            'order_id' => $this->id,
            'from_status' => $from?->value,
            'to_status' => $this->status->value,
            'event' => $event,
            'meta' => $meta,
        ]);
    }
}
