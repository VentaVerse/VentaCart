<?php

namespace App\Support\Costs;

use App\Support\Pricing\Contracts\PricedCatalog;
use App\Support\Pricing\PriceMath;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * The read-only figures under the cost fields: unit cost, profit, margin and markup. Worked out
 * from the regular price and the unit cost on integer units, never floats, by the server from
 * saved values; nothing is worked out while the merchant types.
 */
final class CostFigures
{
    public const NONE = 'no cost';

    public const DASH = '-';

    /**
     * The figures as text. No unit cost reads "no cost" in each; a price of 0 makes profit,
     * margin and markup a dash. Percents have one place, rounded half away from zero.
     *
     * @param  string|int|null  $price
     * @param  string|int|null  $unitCost
     * @return array{unit: string, profit: string, margin: string, markup: string}
     */
    public static function figures(mixed $price, mixed $unitCost, string $symbol = ''): array
    {
        $unit = self::units($unitCost);
        if ($unit === null) {
            return ['unit' => self::NONE, 'profit' => self::NONE, 'margin' => self::NONE, 'markup' => self::NONE];
        }

        $sold = self::units($price) ?? 0;
        $figures = ['unit' => self::asMoney($unit, $symbol), 'profit' => self::DASH, 'margin' => self::DASH, 'markup' => self::DASH];
        if ($sold === 0) {
            return $figures;
        }

        $profit = $sold - $unit;
        $figures['profit'] = self::asMoney($profit, $symbol);
        $figures['margin'] = self::percent($profit, $sold);
        if ($unit !== 0) {
            $figures['markup'] = self::percent($profit, $unit);
        }

        return $figures;
    }

    /**
     * The figures as the boxes above them read. From the stored price and unit cost, or, when
     * the form came back with errors and a posted price or input differs from the stored one,
     * from the posted values through the cost formula. Null when a posted value is not a plain
     * number of 0 or more, so the page hides figures the boxes do not hold.
     *
     * @param  array<string, mixed>|null  $old  the posted input when the form came back, else null
     * @return array{unit: string, profit: string, margin: string, markup: string}|null
     */
    public static function shown(?Model $product, ?array $old, string $symbol = '', string $priceField = 'price'): ?array
    {
        $storedPrice = $product === null ? null : app(PricedCatalog::class)->regularPrice($product, null);
        $storedUnit = $product?->getAttribute('unit_cost');

        $price = $old !== null && array_key_exists($priceField, $old) ? $old[$priceField] : $storedPrice;
        $inputs = [];
        foreach (CostFields::INPUTS as $field) {
            $inputs[$field] = $old !== null && array_key_exists($field, $old) ? $old[$field] : $product?->getAttribute($field);
        }

        if (! CostFields::plain(is_float($price) ? (string) $price : $price) || in_array(false, array_map(fn ($v) => CostFields::plain(is_float($v) ? number_format($v, 4, '.', '') : $v), $inputs), true)) {
            return null;
        }

        try {
            $price = CostFields::stored($price) ?? '0';
            $inputs = array_map(fn ($value) => CostFields::stored($value), $inputs);
            $same = self::units($price) === (self::units($storedPrice) ?? 0);
            foreach ($inputs as $field => $value) {
                $same = $same && self::units($value) === self::units(CostFields::stored($product?->getAttribute($field)));
            }
            if ($same && $product !== null) {
                return self::figures($price, $storedUnit, $symbol);
            }

            $unit = array_filter($inputs, fn (?string $value) => $value !== null) === []
                ? null
                : CostFormula::unitCost($price, ...array_values($inputs));
        } catch (InvalidArgumentException) {
            return null;
        }

        return self::figures($price, $unit, $symbol);
    }

    /** Units as money: the symbol, grouped digits and 2 places, with a minus sign before both. */
    public static function asMoney(int $units, string $symbol = ''): string
    {
        $text = PriceMath::format(PriceMath::cents($units));
        $negative = str_starts_with($text, '-');
        [$whole, $fraction] = explode('.', ltrim($text, '-'));

        return ($negative ? '-' : '').$symbol.number_format((int) $whole).'.'.$fraction;
    }

    /** $part as a share of $whole, to one place, as "12.5%". */
    private static function percent(int $part, int $whole): string
    {
        // Tenths of a percent, rounded half away from zero: part x 1000 / whole.
        $scaled = $part * 1000;
        if (! is_int($scaled)) {
            return self::DASH;
        }
        $tenths = intdiv($scaled, $whole);
        $rest = $scaled % $whole;
        if (abs($rest) * 2 >= abs($whole)) {
            $tenths += ($scaled < 0) === ($whole < 0) ? 1 : -1;
        }

        $sign = $tenths < 0 ? '-' : '';
        $tenths = abs($tenths);

        return $sign.intdiv($tenths, 10).'.'.($tenths % 10).'%';
    }

    private static function units(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return PriceMath::units(is_float($value) ? number_format($value, 4, '.', '') : (string) $value);
    }
}
