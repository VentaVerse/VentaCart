<?php

namespace App\Support\Pricing;

/**
 * What one rule-list write did. `$before` and `$after` hold the rows in scope in their stored
 * form, ordered by id. `$warnings` is keyed `{kind}.{n}` by the position of the row as sent.
 * `$changed` is false when the list matched what was stored, so nothing was written.
 */
class PriceRulesChange
{
    /**
     * @param  'specials'|'discounts'  $kind
     * @param  list<array<string, mixed>>  $before
     * @param  list<array<string, mixed>>  $after
     * @param  array<string, string>  $warnings
     */
    public function __construct(
        public readonly string $kind,
        public readonly int $productId,
        public readonly string $scope,
        public readonly array $before,
        public readonly array $after,
        public readonly array $warnings,
        public readonly bool $changed,
    ) {}
}
