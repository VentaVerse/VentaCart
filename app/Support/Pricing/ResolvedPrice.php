<?php

namespace App\Support\Pricing;

use App\Support\Pricing\Models\ProductDiscount;
use App\Support\Pricing\Models\ProductSpecial;

/** What one buyer pays for one row, and which rule set it. */
final class ResolvedPrice
{
    /** The source when a special set the price. */
    public const SPECIAL = 'special';

    /** The source when a quantity discount set the price. */
    public const DISCOUNT = 'discount';

    /**
     * @param  string  $price  2 places
     * @param  string  $regularPrice  2 places
     * @param  ?string  $source  SPECIAL, DISCOUNT, or null when the regular price stands
     * @param  bool  $allVariationsRule  the winning row is one for all Variations
     * @param  bool  $unpriced  the regular price is 0 and zero prices are not allowed
     * @param  list<PriceCandidate>  $candidates  every row looked at
     */
    public function __construct(
        public readonly string $price,
        public readonly string $regularPrice,
        public readonly ?string $source,
        public readonly ?ProductSpecial $special,
        public readonly ?ProductDiscount $discount,
        public readonly bool $allVariationsRule,
        public readonly bool $unpriced,
        public readonly array $candidates,
    ) {}

    /** The id of the row that set the price, or null when the regular price stands. */
    public function ruleId(): ?int
    {
        $row = $this->special ?? $this->discount;

        return $row === null ? null : (int) $row->getKey();
    }
}
