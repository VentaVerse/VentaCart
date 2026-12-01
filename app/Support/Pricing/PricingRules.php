<?php

namespace App\Support\Pricing;

use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as RowValidator;
use Throwable;

/** The limits and allowed values every pricing writer and validator shares. */
class PricingRules
{
    public const PRICE_TYPES = ['fixed', 'percent'];

    public const MIN_QUANTITY_MAX = 2147483647;

    /** A rule value: no sign, comma, exponent or spaces, at most 11 digits and 4 places. */
    public const VALUE_PATTERN = '/^\d{1,11}(\.\d{1,4})?$/';

    /** The rules for one special row, by field. */
    public function specials(): array
    {
        return [
            'variation_id' => ['nullable', 'integer'],
            'customer_group_id' => ['nullable', 'integer'],
            'price_type' => ['bail', 'required', Rule::in(static::PRICE_TYPES)],
            'value' => ['bail', 'required', $this->plainValue()],
            'starts_at' => ['bail', 'nullable', 'string', $this->moment(end: false)],
            'ends_at' => [
                'bail',
                Rule::requiredIf(fn () => PriceModels::specialEndRequired()),
                'nullable', 'string', $this->moment(end: true),
            ],
        ];
    }

    /** The rules for one discount row, by field. A missing minimum quantity means 1. */
    public function discounts(): array
    {
        return [
            'variation_id' => ['nullable', 'integer'],
            'customer_group_id' => ['nullable', 'integer'],
            'min_quantity' => ['bail', 'nullable', 'integer', 'min:1', 'max:'.static::MIN_QUANTITY_MAX],
            'price_type' => ['bail', 'required', Rule::in(static::PRICE_TYPES)],
            'value' => ['bail', 'required', $this->plainValue()],
        ];
    }

    /** The most rows one list may hold for one variation_id value. */
    public function maxRulesPerList(): int
    {
        return PriceModels::maxRulesPerList();
    }

    /**
     * Checks every row of a list, keyed `{kind}.{n}.{field}`, then the limits that read more
     * than one field: the value against its price type, the end against the start, and a
     * special's window against the other specials for its Variation and group (unless
     * $overlaps is false, for a writer whose caller's contract predates that rule).
     *
     * @param  'specials'|'discounts'  $kind
     * @param  list<mixed>  $rows
     *
     * @throws ValidationException listing every bad field of every row
     */
    public function validate(string $kind, array $rows, bool $overlaps = true): void
    {
        $fields = $kind === 'specials' ? $this->specials() : $this->discounts();
        $rules = ["{$kind}.*" => ['array']];
        foreach ($fields as $field => $fieldRules) {
            $rules["{$kind}.*.{$field}"] = $fieldRules;
        }

        $validator = Validator::make([$kind => $rows], $rules, [
            "{$kind}.*.ends_at.required" => 'An end date is required.',
        ]);

        $validator->after(function (RowValidator $validator) use ($kind, $rows, $overlaps): void {
            foreach ($rows as $n => $row) {
                if (! is_array($row)) {
                    continue;
                }
                $key = "{$kind}.{$n}";
                $errors = $validator->errors();

                if (! $errors->has("{$key}.value") && ! $errors->has("{$key}.price_type")
                    && ($message = $this->valueLimit((string) $row['price_type'], $row['value'])) !== null) {
                    $errors->add("{$key}.value", $message);
                }

                if ($kind === 'specials' && ! $errors->has("{$key}.starts_at") && ! $errors->has("{$key}.ends_at")
                    && ! $this->windowInOrder($row['starts_at'] ?? null, $row['ends_at'] ?? null)) {
                    $errors->add("{$key}.ends_at", 'The end must be on or after the start.');
                }
            }

            if ($kind === 'specials' && $overlaps) {
                $this->addOverlaps($validator, $rows);
            }
        });

        $validator->validate();
    }

    /**
     * The specials that share a Variation and a group with an earlier row of the list and run
     * in a window that overlaps it, keyed `specials.{n}.starts_at`, the later row of each pair
     * carrying the message. A missing side of a window is open and both ends are inclusive, as
     * DateWindow reads them. NULL is a key of its own on both columns, so an every-group row
     * beside a group's row is not a duplicate: the lowest price wins between them. Sorted by
     * start, so a long list costs no more than its sort.
     *
     * The rows carry variation_id, customer_group_id, starts_at and ends_at, each id an integer,
     * a numeric string or empty, and each date one that parses.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, string>
     */
    public function specialOverlaps(array $rows): array
    {
        $buckets = [];
        foreach ($rows as $n => $row) {
            $start = DateWindow::start($row['starts_at'] ?? null);
            $end = DateWindow::end($row['ends_at'] ?? null);
            $key = $this->keyPart($row['variation_id'] ?? null).':'.$this->keyPart($row['customer_group_id'] ?? null);

            $buckets[$key][] = [
                'n' => $n,
                'start' => $start === null ? PHP_INT_MIN : $start->getTimestamp(),
                'end' => $end === null ? PHP_INT_MAX : $end->getTimestamp(),
            ];
        }

        $overlapping = [];
        foreach ($buckets as $windows) {
            usort($windows, fn (array $a, array $b) => [$a['start'], $a['n']] <=> [$b['start'], $b['n']]);

            // The window reaching furthest so far: any later start on or before its end overlaps it.
            $reach = null;
            foreach ($windows as $window) {
                if ($reach !== null && $window['start'] <= $reach['end']) {
                    $overlapping[max($window['n'], $reach['n'])] = true;
                }
                if ($reach === null || $window['end'] > $reach['end']) {
                    $reach = $window;
                }
            }
        }

        ksort($overlapping);
        $errors = [];
        foreach (array_keys($overlapping) as $n) {
            $errors["specials.{$n}.starts_at"] = 'Another special for this Variation and group runs in an overlapping window.';
        }

        return $errors;
    }

    /**
     * Why a well-formed value is out of range for its type, or null when it is in range. A
     * percent is above 0 and below 100. A fixed value is 0 or more, and above 0 when zero
     * prices are not allowed.
     *
     * @param  string|int  $value  a value that matched VALUE_PATTERN
     */
    public function valueLimit(string $type, mixed $value): ?string
    {
        $units = PriceMath::units($value);

        if ($type === 'percent' && ($units <= 0 || $units >= 100 * PriceMath::SCALE)) {
            return 'A percent must be above 0 and below 100.';
        }

        if ($type === 'fixed' && $units === 0 && ! PriceModels::allowZeroPrice()) {
            return 'A fixed value must be above 0.';
        }

        return null;
    }

    /**
     * Adds the overlap message for the specials with no other error. A row with an error
     * already has its message, and its dates or ids may not even parse, so it takes no part.
     *
     * @param  list<mixed>  $rows
     */
    protected function addOverlaps(RowValidator $validator, array $rows): void
    {
        $errors = $validator->errors();
        $checked = [];

        foreach ($rows as $n => $row) {
            if (is_array($row) && ! $errors->has("specials.{$n}") && ! $errors->has("specials.{$n}.*")) {
                $checked[$n] = $row;
            }
        }

        foreach ($this->specialOverlaps($checked) as $key => $message) {
            $errors->add($key, $message);
        }
    }

    /** An id as a key part; NULL and an empty string are their own part. */
    protected function keyPart(mixed $id): string
    {
        return $id === null || $id === '' ? 'all' : (string) (int) $id;
    }

    /** A missing side is open, so only two dates can be out of order. */
    protected function windowInOrder(mixed $start, mixed $end): bool
    {
        $start = DateWindow::start($start);
        $end = DateWindow::end($end);

        return $start === null || $end === null || $end->greaterThanOrEqualTo($start);
    }

    /** Only an integer or a string is accepted, even when a fractional number looks whole: it may already have lost a digit. */
    protected function plainValue(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! (is_int($value) || is_string($value)) || ! preg_match(static::VALUE_PATTERN, (string) $value)) {
                $fail('The value must be a plain number with at most 11 digits and 4 decimal places.');
            }
        };
    }

    protected function moment(bool $end): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($end): void {
            try {
                $end ? DateWindow::end($value) : DateWindow::start($value);
            } catch (Throwable) {
                $fail($end ? 'The end is not a date.' : 'The start is not a date.');
            }
        };
    }
}
