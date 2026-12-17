<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cart extends Model
{
    protected $fillable = [
        'store_id', 'customer_id', 'session_id', 'expires_at', 'coupon_code',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    /**
     * The order this cart's lines last became. Written by checkout only,
     * which is why it is not fillable.
     */
    public function placedOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'placed_order_id');
    }

    /**
     * Carts holding at least one line whose product is still for sale:
     * the ones worth reminding a shopper of. A line whose product is gone
     * stays in its cart but is never advertised.
     */
    public function scopeWithBuyableLines(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->whereHas('items', fn ($items) => $items->whereHas('product', fn ($product) => $product->where('is_active', true)));
    }

    public function getTotalAttribute(): float
    {
        return $this->items->sum(fn($item) => $item->price * $item->quantity);
    }
}
