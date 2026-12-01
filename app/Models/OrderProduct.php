<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderProduct extends Model
{
    protected $fillable = [
        'order_id', 'product_id', 'product_variant_id',
        'name', 'sku', 'image', 'variant_label',
        'price', 'quantity', 'total',
        'is_custom',
        // The rule the line was priced by: the price before it, 'special',
        // 'discount' or empty for the regular price, and the rule's id.
        // Older lines and hand-priced lines leave them empty.
        'regular_price', 'price_source', 'price_rule_id',
        // What one unit cost the store when the line was written. Lines written before
        // costs were recorded, and custom lines, leave it empty.
        'unit_cost',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'total' => 'decimal:2',
            'regular_price' => 'decimal:2',
            'price_rule_id' => 'integer',
            'unit_cost' => 'decimal:4',
            'is_custom' => 'boolean',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }
}
