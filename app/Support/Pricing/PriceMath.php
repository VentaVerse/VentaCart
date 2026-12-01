<?php

namespace App\Support\Pricing;

use InvalidArgumentException;

/**
 * Exact money math on PHP integers, with no extension and no binary
 * fraction anywhere in the path.
 *
 * A stored amount is a decimal with 4 places, held here as an int of
 * ten-thousandths ("units": 1200.5 is 12005000). A price someone pays is an
 * int of centavos. Rounding happens once, from units to centavos, half away
 * from zero, so 333.335 gives 333.34 on every host.
 */
class PriceMath
{
    /** Units per whole amount: four decimal places. */
    public const SCALE = 10000;

    private const PLAIN_DECIMAL = '/^(-?)(\d+)(?:\.(\d+))?\z/';

    /** Units per centavo. */
    private const UNITS_PER_CENT = 100;

    /** 100 percent in units, the top of a percent's range. */
    private const WHOLE_PERCENT = 1000000;

    /** Units x percent units per centavo: 10^4 x 10^4 x 100 / 100. */
    private const PERCENT_DIVISOR = 100000000;

    /**
     * A plain decimal as units. Accepts an optional minus sign, digits, and
     * at most 4 places once trailing zeros are dropped. Anything a person or
     * a locale might type instead (a comma, an exponent, a plus sign, spaces,
     * a bare ".5") is refused rather than guessed at.
     *
     * The parameter is untyped on purpose: a typed string|int parameter
     * would let PHP truncate an inexact number such as 1.5 to 1 before this
     * body runs, so the raw value is checked here instead.
     *
     * @param  string|int  $value
     *
     * @throws InvalidArgumentException when the value is not a plain decimal or does not fit an int
     */
    public static function units(mixed $value): int
    {
        if (! is_int($value) && ! is_string($value)) {
            throw new InvalidArgumentException('Expected a decimal string or an int, got '.get_debug_type($value));
        }

        if (is_int($value)) {
            $max = intdiv(PHP_INT_MAX, self::SCALE);

            if ($value > $max || $value < -$max) {
                throw new InvalidArgumentException("Out of range: {$value}");
            }

            return $value * self::SCALE;
        }

        if (! preg_match(self::PLAIN_DECIMAL, $value, $parts)) {
            throw new InvalidArgumentException("Not a plain decimal: {$value}");
        }

        $fraction = rtrim($parts[3] ?? '', '0');

        if (strlen($fraction) > 4) {
            throw new InvalidArgumentException("Not a plain decimal: {$value}");
        }

        $whole = ltrim($parts[2], '0');

        // Sixteen digits would already overflow once scaled; checking the
        // length first keeps the cast below from saturating silently.
        if (strlen($whole) > 15) {
            throw new InvalidArgumentException("Out of range: {$value}");
        }

        $units = (int) $whole * self::SCALE + (int) str_pad($fraction, 4, '0');

        // An int product past PHP_INT_MAX is no longer an int in PHP.
        if (! is_int($units)) {
            throw new InvalidArgumentException("Out of range: {$value}");
        }

        return $parts[1] === '-' ? -$units : $units;
    }

    /**
     * Units rounded to centavos, half away from zero.
     *
     * @param  int  $units
     */
    public static function cents(mixed $units): int
    {
        static::requireInt($units);

        $cents = intdiv($units, self::UNITS_PER_CENT);
        $rest = $units % self::UNITS_PER_CENT;

        if ($rest >= self::UNITS_PER_CENT / 2) {
            return $cents + 1;
        }

        if ($rest <= -self::UNITS_PER_CENT / 2) {
            return $cents - 1;
        }

        return $cents;
    }

    /**
     * $units less $percentUnits percent, rounded once to centavos, half up.
     *
     * The exact result is units x (100 - p) / 10^8 centavos. The plain
     * product can pass PHP_INT_MAX at the column maximum, so the value is
     * split at 10^8 and each half is multiplied on its own: the high half
     * divides exactly, and the low half's product stays below 10^14.
     *
     * @param  int  $units
     * @param  int  $percentUnits
     *
     * @throws InvalidArgumentException when $units is negative or the percent is outside 0 to 100
     */
    public static function percentCents(mixed $units, mixed $percentUnits): int
    {
        static::requireInt($units);
        static::requireInt($percentUnits);

        if ($units < 0) {
            throw new InvalidArgumentException("A percent applies to an amount of 0 or more: {$units}");
        }

        if ($percentUnits < 0 || $percentUnits > self::WHOLE_PERCENT) {
            throw new InvalidArgumentException("A percent is between 0 and 100: {$percentUnits}");
        }

        $k = self::WHOLE_PERCENT - $percentUnits;
        $q = intdiv($units, self::PERCENT_DIVISOR);
        $r = $units % self::PERCENT_DIVISOR;
        $n = $r * $k;
        $cents = $q * $k + intdiv($n, self::PERCENT_DIVISOR);

        return $n % self::PERCENT_DIVISOR * 2 >= self::PERCENT_DIVISOR ? $cents + 1 : $cents;
    }

    /**
     * $base plus $percentUnits percent of $units, rounded once to units, half away from
     * zero: the unit cost formula's arithmetic.
     *
     * The exact percent part is units x percent units / 10^6 units. The value is split at
     * 10^6 so each product stays an int at the column maximum, and the remainder is kept
     * until the base is added, so the sum is rounded rather than each part.
     *
     * @param  int  $base
     * @param  int  $units
     * @param  int  $percentUnits
     *
     * @throws InvalidArgumentException when an argument is not an int or the result does not fit one
     */
    public static function plusPercentOf(mixed $base, mixed $units, mixed $percentUnits): int
    {
        static::requireInt($base);
        static::requireInt($units);
        static::requireInt($percentUnits);

        $divisor = self::SCALE * 100;
        $sign = ($units < 0) === ($percentUnits < 0) ? 1 : -1;
        $u = abs($units);
        $p = abs($percentUnits);
        $high = is_int($u) && is_int($p) ? intdiv($u, $divisor) * $p : null;
        $low = is_int($high) ? ($u % $divisor) * $p : null;
        $whole = is_int($low) ? $high + intdiv($low, $divisor) : null;
        $total = is_int($whole) ? $base + $sign * $whole : null;

        // abs(PHP_INT_MIN), and an int sum or product past PHP_INT_MAX, are no longer ints.
        if (! is_int($total)) {
            throw new InvalidArgumentException("Out of range: {$base} + {$percentUnits} percent units of {$units}");
        }

        $rest = $sign * ($low % $divisor);

        // Give the remainder the total's sign, so half away from zero is read off it alone.
        if ($total > 0 && $rest < 0) {
            $total--;
            $rest += $divisor;
        } elseif ($total < 0 && $rest > 0) {
            $total++;
            $rest -= $divisor;
        }

        if ($rest * 2 >= $divisor) {
            return $total + 1;
        }

        if ($rest * 2 <= -$divisor) {
            return $total - 1;
        }

        return $total;
    }

    /**
     * The price a special or discount row gives one Variation, in centavos,
     * never below 0. An app that filters by price in SQL (an on-sale list,
     * say) mirrors this formula, so a change here must be made there too.
     *
     * - fixed, for all Variations: value + (regular - product price). The row
     *   is written against the product price, and each Variation keeps its
     *   own gap to that price.
     * - fixed, for one Variation (or a product without Variations): value.
     * - percent: regular less value percent, rounded once.
     *
     * The money parameters are untyped for the reason given on units().
     *
     * @param  string  $type  'fixed' or 'percent'
     * @param  string|int  $value  the row's value
     * @param  string|int  $regular  this Variation's regular price
     * @param  string|int  $productPrice  the product's own price
     *
     * @throws InvalidArgumentException on an unknown type or a value that is not a plain decimal
     */
    public static function rulePrice(string $type, mixed $value, mixed $regular, mixed $productPrice, bool $allVariations): int
    {
        $cents = match ($type) {
            'fixed' => $allVariations
                ? self::cents(self::units($value) + (self::units($regular) - self::units($productPrice)))
                : self::cents(self::units($value)),
            'percent' => self::percentCents(self::units($regular), self::units($value)),
            default => throw new InvalidArgumentException("Unknown price type: {$type}"),
        };

        return max(0, $cents);
    }

    /**
     * Centavos as a decimal string with 2 places: 110000 is '1100.00'.
     *
     * @param  int  $cents
     */
    public static function format(mixed $cents): string
    {
        static::requireInt($cents);

        return self::decimal($cents, self::UNITS_PER_CENT, 2);
    }

    /**
     * Units as a decimal string with 4 places: 12005000 is '1200.5000'.
     *
     * @param  int  $units
     */
    public static function formatUnits(mixed $units): string
    {
        static::requireInt($units);

        return self::decimal($units, self::SCALE, 4);
    }

    /**
     * Refuses anything but an int. An int parameter type would truncate an
     * inexact number silently, so the amount entries take the raw value.
     */
    protected static function requireInt(mixed $value): void
    {
        if (! is_int($value)) {
            throw new InvalidArgumentException('Expected an int, got '.get_debug_type($value));
        }
    }

    private static function decimal(int $amount, int $scale, int $places): string
    {
        $sign = $amount < 0 ? '-' : '';
        $whole = abs(intdiv($amount, $scale));
        $fraction = abs($amount % $scale);

        return $sign.$whole.'.'.str_pad((string) $fraction, $places, '0', STR_PAD_LEFT);
    }
}
