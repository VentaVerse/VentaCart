<?php

namespace App\Support\Pricing\Models;

use App\Support\Pricing\PriceModels;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A quantity discount: an always-on price for buyers of at least min_quantity. A null
 * customer_group_id is for every group and a null variation_id for every Variation. price_type
 * says whether value is a fixed price or a percent off.
 */
class ProductDiscount extends Model
{
    protected $table = 'product_discounts';

    protected $fillable = [
        'product_id', 'variation_id', 'customer_group_id', 'min_quantity', 'price_type', 'value',
        'created_by', 'created_by_name',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:4',
            'product_id' => 'integer',
            'min_quantity' => 'integer',
            'customer_group_id' => 'integer',
            'variation_id' => 'integer',
            'created_by' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(PriceModels::model('product'), 'product_id');
    }

    public function variation(): BelongsTo
    {
        return $this->belongsTo(PriceModels::model('variation'), 'variation_id');
    }

    public function customerGroup(): BelongsTo
    {
        return $this->belongsTo(PriceModels::model('customer_group'), 'customer_group_id');
    }
}
