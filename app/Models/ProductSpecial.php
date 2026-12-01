<?php

namespace App\Models;

use App\Support\Pricing\Models\ProductSpecial as BaseProductSpecial;

/**
 * A store's special: a price for a time, for every customer group and every Variation, or for
 * one of each. The dates are store time (see App\Support\Pricing\DateWindow). Ask isRunningAt()
 * or the runningAt() scope whether one applies; never compare the dates by hand.
 */
class ProductSpecial extends BaseProductSpecial
{
    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'value' => 'decimal:4',
        ]);
    }
}
