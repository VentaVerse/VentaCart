<?php

namespace App\Support\Pricing\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * One product's specials or discounts were replaced within a scope, after commit. An unchanged
 * list fires nothing. `$before` and `$after` hold the rows in scope in their stored form;
 * the user is the person who saved the list, when one did.
 */
class PriceRulesChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  'specials'|'discounts'  $kind
     * @param  list<array<string, mixed>>  $before
     * @param  list<array<string, mixed>>  $after
     */
    public function __construct(
        public readonly int $productId,
        public readonly string $kind,
        public readonly string $scope,
        public readonly array $before,
        public readonly array $after,
        public readonly ?int $userId,
        public readonly ?string $userName,
    ) {}
}
