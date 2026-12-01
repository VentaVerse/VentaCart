<?php

namespace App\Models;

use App\Support\Pricing\Models\ProductDiscount as BaseProductDiscount;

/**
 * A store's quantity discount: an always-on price from a minimum quantity, for every customer
 * group and every Variation, or for one of each.
 */
class ProductDiscount extends BaseProductDiscount
{
    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'value' => 'decimal:4',
        ]);
    }
}
