<?php

namespace App\Support\Costs;

use App\Support\Pricing\PriceMath;
use InvalidArgumentException;

/**
 * The cost fields: their names, labels, validation rules and how a stored or typed value reads.
 *
 * A product or Variation has three inputs (a fixed amount, a share of the price and an
 * additional amount) and the unit cost worked out from them. A blank input and a 0 both mean no
 * cost, so a 0 is stored as empty: a store that never entered a cost must not report every sale
 * as pure profit.
 */
final class CostFields
{
    /** The inputs of a product without Variations. */
    public const INPUTS = ['cost_amount', 'cost_percentage', 'cost_additional'];

    /** The inputs a Variation row shows: a share of the price is a product-level idea. */
    public const VARIATION_INPUTS = ['cost_amount', 'cost_additional'];

    /** Every cost column of a product or Variation. */
    public const COLUMNS = ['cost_amount', 'cost_percentage', 'cost_additional', 'unit_cost'];

    /** The largest amount a 15,4 column holds. */
    public const MAX_AMOUNT = '99999999999.9999';

    /** @var array<string, array{label: string, help: string, kind: string}> */
    public const FIELDS = [
        'cost_amount' => ['label' => 'Cost', 'help' => 'A fixed amount per unit.', 'kind' => 'money'],
        'cost_percentage' => ['label' => 'Cost %', 'help' => 'A share of the price.', 'kind' => 'percent'],
        'cost_additional' => ['label' => 'Additional cost', 'help' => 'Shipping from the supplier and the like, per unit.', 'kind' => 'money'],
    ];

    /** A plain decimal of 0 or more: no sign, comma, exponent or spaces. */
    private const PLAIN = '/^\d+(?:\.\d+)?$/';

    /**
     * The rules of the cost inputs, under $prefix. With a Variation prefix (one that ends in
     * ".*.") only the Variation inputs are covered.
     *
     * @return array<string, list<string>>
     */
    public static function rules(string $prefix = ''): array
    {
        $inputs = str_ends_with($prefix, '*.') ? self::VARIATION_INPUTS : self::INPUTS;
        $rules = [];
        foreach ($inputs as $field) {
            $rules[$prefix.$field] = self::FIELDS[$field]['kind'] === 'percent'
                ? ['nullable', 'numeric', 'regex:'.self::PLAIN, 'min:0', 'max:100', 'decimal:0,2']
                : ['nullable', 'numeric', 'regex:'.self::PLAIN, 'min:0', 'max:'.self::MAX_AMOUNT, 'decimal:0,4'];
        }

        return $rules;
    }

    /**
     * Messages for the rules above, in the merchant's words.
     *
     * @return array<string, string>
     */
    public static function messages(string $prefix = ''): array
    {
        $messages = [];
        foreach (self::rules($prefix) as $key => $rules) {
            $field = substr($key, strrpos($key, '.') === false ? 0 : strrpos($key, '.') + 1);
            $label = self::FIELDS[$field]['label'];
            $messages[$key.'.numeric'] = "{$label} must be a number.";
            $messages[$key.'.regex'] = "{$label} must be a plain number, such as 600 or 12.50.";
            $messages[$key.'.min'] = "{$label} cannot be below 0.";
            $messages[$key.'.max'] = self::FIELDS[$field]['kind'] === 'percent'
                ? "{$label} cannot be above 100."
                : "{$label} is too large.";
            $messages[$key.'.decimal'] = self::FIELDS[$field]['kind'] === 'percent'
                ? "{$label} takes at most 2 decimal places."
                : "{$label} takes at most 4 decimal places.";
        }

        return $messages;
    }

    /**
     * A value as stored: null for blank or 0 (no cost), else a plain decimal string. A float is
     * read at 4 places, as a decimal column would hold it.
     *
     * @throws InvalidArgumentException when the value is not a plain decimal of 0 or more
     */
    public static function stored(mixed $value): ?string
    {
        if ($value === null || $value === '' || $value === false) {
            return null;
        }

        if (is_float($value)) {
            $value = number_format($value, 4, '.', '');
        }

        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }

        $units = PriceMath::units($text);
        if ($units < 0) {
            throw new InvalidArgumentException("A cost is 0 or more: {$text}");
        }

        return $units === 0 ? null : PriceMath::formatUnits($units);
    }

    /** Whether a typed value is a plain number of 0 or more, or blank. */
    public static function plain(mixed $value): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        if (is_int($value)) {
            return $value >= 0;
        }

        return is_string($value) && preg_match(self::PLAIN, trim($value)) === 1;
    }

    /**
     * A stored amount as the plain decimal an input holds: trailing zeros past two places
     * dropped, so "600.0000" reads "600.00" and "12.3450" reads "12.345". Null for no amount.
     */
    public static function decimal(mixed $amount): ?string
    {
        if ($amount === null || $amount === '') {
            return null;
        }

        $text = is_float($amount) ? number_format($amount, 4, '.', '') : (string) $amount;
        if (preg_match('/^(-?\d+)\.(\d*?)0*$/', $text, $m) === 1) {
            return $m[1].'.'.str_pad($m[2], 2, '0');
        }

        return $text;
    }
}
