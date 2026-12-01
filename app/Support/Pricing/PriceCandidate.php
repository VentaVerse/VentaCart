<?php

namespace App\Support\Pricing;

use App\Support\Pricing\Models\ProductDiscount;
use App\Support\Pricing\Models\ProductSpecial;

/**
 * One special or discount row the resolver looked at, with the price it gives this
 * Variation, or why it was left out. A row that took part has no reason.
 */
readonly class PriceCandidate
{
    public const NOT_RUNNING = 'not_running';

    public const OTHER_GROUP = 'other_group';

    public const QUANTITY_NOT_REACHED = 'quantity_not_reached';

    /** Replaced by the Variation's own row. */
    public const REPLACED = 'replaced';

    public const NOT_BELOW_REGULAR = 'not_below_regular';

    /**
     * @param  string  $kind  'special' or 'discount'
     * @param  ?string  $price  2 places; null when the row was left out before it was priced
     */
    public function __construct(
        public string $kind,
        public ProductSpecial|ProductDiscount $row,
        public ?string $price,
        public ?string $reason,
    ) {}
}
