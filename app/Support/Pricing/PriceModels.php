<?php

namespace App\Support\Pricing;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * The model map and settings of the pricing module. The shared code never names an app's model
 * class: it asks for a kind (product, variation, customer_group, product_special,
 * product_discount or user) and gets the class the app set in config/pricing.php under
 * models.*.
 */
final class PriceModels
{
    public const KINDS = ['product', 'variation', 'customer_group', 'product_special', 'product_discount', 'user'];

    /** @return class-string<Model> */
    public static function model(string $kind): string
    {
        if (! in_array($kind, self::KINDS, true)) {
            throw new InvalidArgumentException("Unknown pricing model kind [{$kind}].");
        }

        $class = config("pricing.models.{$kind}");

        if (! is_string($class) || ! is_subclass_of($class, Model::class)) {
            throw new InvalidArgumentException("pricing.models.{$kind} must name an Eloquent model class.");
        }

        return $class;
    }

    /** A fresh instance of the mapped class. */
    public static function make(string $kind): Model
    {
        $class = self::model($kind);

        return new $class;
    }

    /** The table the mapped class reads. */
    public static function table(string $kind): string
    {
        return self::make($kind)->getTable();
    }

    /** The mapped class of one list's rows: 'specials' or 'discounts'. */
    public static function rule(string $kind): string
    {
        return self::model($kind === 'specials' ? 'product_special' : 'product_discount');
    }

    /** Whether a special must have an end date. */
    public static function specialEndRequired(): bool
    {
        return (bool) config('pricing.special_end_required', false);
    }

    /** Whether a price of 0 is a real price rather than no price yet. */
    public static function allowZeroPrice(): bool
    {
        return (bool) config('pricing.allow_zero_price', true);
    }

    /** The most rows one list may hold for one variation_id value. */
    public static function maxRulesPerList(): int
    {
        return max(1, (int) config('pricing.max_rules_per_list', 50));
    }

    /** The most quantities the price summary shows per customer group. */
    public static function summaryTiers(): int
    {
        return max(1, (int) config('pricing.summary.tiers', 10));
    }

    /** The most prices the price summary draws. */
    public static function summaryCells(): int
    {
        return max(1, (int) config('pricing.summary.cells', 2000));
    }
}
