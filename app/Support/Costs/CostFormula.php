<?php

namespace App\Support\Costs;

use App\Support\Pricing\PriceMath;

/**
 * The unit cost of one product or Variation: what one unit costs the store.
 */
final class CostFormula
{
    /**
     * Unit cost as a 4-place string: amount + percentage / 100 x price + additional, rounded
     * once to 4 places, half away from zero. A null input counts as 0.
     *
     * Worked on integer units, so a value exactly half a ten-thousandth rounds up on every host,
     * where a binary float could land just below the half and round down.
     *
     * Each input is a plain decimal string or an int of at most 4 places, as the model casts
     * give. A float is refused, like everywhere else in the money path. The parameters are
     * untyped so PHP cannot coerce a float before the check.
     *
     * @param  string|int  $price  the regular price, never a special
     * @param  string|int|null  $amount
     * @param  string|int|null  $percentage
     * @param  string|int|null  $additional
     *
     * @throws \InvalidArgumentException when an input is a float, not a plain decimal or out of range
     */
    public static function unitCost(mixed $price, mixed $amount, mixed $percentage, mixed $additional): string
    {
        $base = self::units($amount) + self::units($additional);

        return PriceMath::formatUnits(PriceMath::plusPercentOf($base, self::units($price), self::units($percentage)));
    }

    private static function units(mixed $value): int
    {
        return $value === null ? 0 : PriceMath::units($value);
    }
}
