<?php

namespace Tests\Feature\Costs;

use App\Support\Costs\CostFormula;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/** The unit cost formula on integer units: one rounding, half away from zero, at 4 places. */
class CostFormulaTest extends TestCase
{
    public function test_it_matches_the_worked_examples(): void
    {
        // 600 + 5% of 1200 + 20.
        $this->assertSame('680.0000', CostFormula::unitCost('1200.0000', '600.0000', '5.00', '20.0000'));
        $this->assertSame('740.0000', CostFormula::unitCost('2400', '600', '5', '20'));
        $this->assertSame('780.0000', CostFormula::unitCost('1200', '600', '5', '120'));
        $this->assertSame('33.2997', CostFormula::unitCost('999.9900', null, '3.33', null));
    }

    public function test_an_amount_alone_is_the_unit_cost(): void
    {
        $this->assertSame('600.0000', CostFormula::unitCost('1000.00', '600', null, null));
        $this->assertSame('12.3450', CostFormula::unitCost('1000.00', '12.345', null, null));
    }

    public function test_null_inputs_count_as_zero(): void
    {
        $this->assertSame('0.0000', CostFormula::unitCost(0, null, null, null));
        $this->assertSame('20.0000', CostFormula::unitCost('1000', null, null, '20'));
    }

    /**
     * Where the exact value sits on half a unit, a binary float can land just below it and round
     * down. The exact formula rounds up, as decimal arithmetic does.
     */
    public function test_an_exact_half_rounds_up_where_a_float_rounds_down(): void
    {
        $this->assertSame('0.0050', CostFormula::unitCost('0.09', '0', '5.50', '0'));
        $this->assertSame('40072.6697', CostFormula::unitCost('45666.86', '0', '87.75', '0'));
        $this->assertSame('5749.0603', CostFormula::unitCost('18158.75', '0', '31.66', '0'));
    }

    public function test_it_keeps_the_fourth_place_at_the_largest_price(): void
    {
        $this->assertSame('99999999999.9999', CostFormula::unitCost('99999999999.9999', '0', '100', '0'));
        $this->assertSame('79069286146.4155', CostFormula::unitCost('97918157866.2274', '40724535526.0009', '39.16', '0'));
    }

    public function test_a_float_or_a_value_that_is_not_a_plain_decimal_is_refused(): void
    {
        foreach ([['1e3', '0', '5', '0'], [1000.0, '600', null, null], ['1000', 600.5, null, null], ['1000', '600', 5.0, null], ['1000', '1,200', null, null]] as $inputs) {
            try {
                CostFormula::unitCost(...$inputs);
                $this->fail('Accepted '.var_export($inputs, true));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
