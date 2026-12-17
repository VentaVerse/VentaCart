<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CartItem extends Model
{
    protected $fillable = [
        'cart_id', 'product_id', 'product_variant_id',
        'quantity', 'name', 'variant_label', 'price', 'sku', 'image', 'is_selected',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'is_selected' => 'boolean',
        ];
    }

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Serialized into the storefront's Alpine payloads. */
    protected $appends = ['image'];

    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    /**
     * Can this line no longer be bought whatever its quantity? True when its
     * product is gone, switched off or hidden, or its variation is (see
     * CartLineState). A cart keeps such a line so the shopper sees what
     * changed; it is never ordered.
     */
    public function isUnavailable(): bool
    {
        return in_array(
            \App\Support\CartLineState::of($this, false),
            [\App\Support\CartLineState::GONE, \App\Support\CartLineState::VARIATION],
            true,
        );
    }

    public function getLineTotalAttribute(): float
    {
        return $this->price * $this->quantity;
    }

    /**
     * The order this line was last placed as, written by checkout only,
     * which is why it is not fillable. Paying that order removes the line.
     */
    public function placedOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'placed_order_id');
    }

    /**
     * The one picture for this line, resolved in one place because the cart,
     * the mini cart and the checkout summary were each answering it their own
     * way and none of them asked the variant.
     *
     * The colourway's own photo first: it is what the shopper picked and what
     * they expect to recognise in their cart. Then the product's primary
     * image, then its first gallery image for a product whose primary was
     * never set. Last, the picture saved on the line when it was added, so a
     * line whose product is gone still shows what it was.
     */
    public function getImageAttribute(): ?string
    {
        return $this->productVariant?->image
            ?: $this->product?->image
            ?: $this->product?->images?->first()?->path
            ?: ($this->attributes['image'] ?? null);
    }
}
