<?php

namespace Extensions\ErpSync\Http;

use App\Support\Costs\CostFields;
use App\Support\Pricing\PriceMath;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/**
 * The version 1 `cost` field, which the ERP sends and reads as a product's or Variation's unit
 * cost. A cost the ERP sends replaces the whole breakdown, so the unit cost is exactly what it
 * sent: the amount becomes the cost, and the share of the price and the additional cost are
 * cleared. A cost of 0 means no cost.
 */
final class CostField
{
    /**
     * The cost columns a sent `cost` writes.
     *
     * @return array{cost_amount: ?string, cost_percentage: null, cost_additional: null}
     */
    public static function columns(mixed $sent): array
    {
        return [
            'cost_amount' => CostFields::stored(self::plain($sent)),
            'cost_percentage' => null,
            'cost_additional' => null,
        ];
    }

    /**
     * The columns a product-level `cost` writes, or none for a product that has or is getting
     * Variations: such a product holds no cost of its own, so the cost is dropped and logged
     * rather than refused, and the rest of the push still lands.
     *
     * @return array<string, ?string>
     */
    public static function forProduct(mixed $sent, bool $hasVariations, string $sku): array
    {
        if (! $hasVariations) {
            return self::columns($sent);
        }

        if (CostFields::stored(self::plain($sent)) !== null) {
            Log::info('ERP sync: a product cost was dropped because the product has Variations; each Variation carries its own.', ['sku' => $sku]);
        }

        return [];
    }

    /** The unit cost as the ERP reads it: 2 places, and "0.00" when there is none. */
    public static function read(Model $row): string
    {
        $unit = CostFields::stored($row->getAttribute('unit_cost'));

        return PriceMath::format($unit === null ? 0 : PriceMath::cents(PriceMath::units($unit)));
    }

    /**
     * A validated number as a plain decimal. JSON hands over floats and ints; a value with more
     * than 4 places is rounded to 4, as the column would hold it.
     */
    private static function plain(mixed $sent): mixed
    {
        if ($sent === null || $sent === '') {
            return null;
        }

        if (is_int($sent)) {
            return (string) $sent;
        }

        if (is_float($sent) || (is_string($sent) && is_numeric($sent) && preg_match('/^\d+(?:\.\d{1,4})?$/', trim($sent)) !== 1)) {
            return number_format((float) $sent, 4, '.', '');
        }

        return trim((string) $sent);
    }
}
