<?php

namespace App\Support\Pricing;

use RuntimeException;

/** Thrown when a move would lower any price, even by one centavo. */
class PriceMatrixLowered extends RuntimeException
{
    /** @param  list<string>  $lowered  one line per price that would fall */
    public function __construct(public readonly array $lowered)
    {
        parent::__construct(count($lowered).(count($lowered) === 1 ? ' price' : ' prices').' would fall: '.$lowered[0]);
    }
}
