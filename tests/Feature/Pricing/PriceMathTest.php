<?php

namespace Tests\Feature\Pricing;

use App\Support\Pricing\PriceMath;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/** Exact integer money: parsing, rounding once half away from zero, and the rule price. */
class PriceMathTest extends TestCase
{
    public function test_units_and_format_round_trip(): void
    {
        $this->assertSame(12000000, PriceMath::units('1200'));
        $this->assertSame(1, PriceMath::units('0.0001'));
        $this->assertSame(12005000, PriceMath::units('1200.50000'));
        $this->assertSame('1200.5000', PriceMath::formatUnits(12005000));
        $this->assertSame(12000000, PriceMath::units(1200));
        $this->assertSame(-12005000, PriceMath::units('-1200.5'));
        $this->assertSame('-1200.5000', PriceMath::formatUnits(-12005000));
        $this->assertSame('0.0001', PriceMath::formatUnits(1));
        $this->assertSame('-0.0001', PriceMath::formatUnits(-1));
        $this->assertSame(999999999999999, PriceMath::units('99999999999.9999'));
        $this->assertSame('99999999999.9999', PriceMath::formatUnits(999999999999999));
    }

    public function test_format_gives_two_places(): void
    {
        $this->assertSame('1100.00', PriceMath::format(110000));
        $this->assertSame('0.00', PriceMath::format(0));
        $this->assertSame('0.05', PriceMath::format(5));
        $this->assertSame('-0.51', PriceMath::format(-51));
    }

    public function test_units_refuses_anything_but_a_plain_decimal(): void
    {
        foreach (['1,200', '1e3', ' 900', '900 ', '', '.5', '900.12345', 'abc', '0x10', '+900', '900.', '-', '1.2.3', "900\n"] as $value) {
            try {
                PriceMath::units($value);
                $this->fail("Accepted {$value}");
            } catch (InvalidArgumentException $e) {
                $this->assertSame("Not a plain decimal: {$value}", $e->getMessage());
            }
        }
    }

    public function test_units_refuses_a_value_too_large_for_an_integer(): void
    {
        foreach (['99999999999999999999', '922337203685478', 922337203685478, -922337203685478] as $value) {
            try {
                PriceMath::units($value);
                $this->fail("Accepted {$value}");
            } catch (InvalidArgumentException $e) {
                $this->assertSame("Out of range: {$value}", $e->getMessage());
            }
        }
    }

    public function test_cents_rounds_half_away_from_zero(): void
    {
        $this->assertSame(50, PriceMath::cents(5049));
        $this->assertSame(51, PriceMath::cents(5050));
        $this->assertSame(-51, PriceMath::cents(-5050));
        $this->assertSame(-50, PriceMath::cents(-5049));
        $this->assertSame(33334, PriceMath::cents(3333350));
        $this->assertSame(0, PriceMath::cents(49));
        $this->assertSame(10000000000000, PriceMath::cents(999999999999999));
    }

    public function test_percent_cents_rounds_once(): void
    {
        $this->assertSame(33334, PriceMath::percentCents(PriceMath::units('666.67'), PriceMath::units('50')));
        $this->assertSame(108000, PriceMath::percentCents(PriceMath::units('1200'), PriceMath::units('10')));
        $this->assertSame(0, PriceMath::percentCents(PriceMath::units('0'), PriceMath::units('25')));
        $this->assertSame(120000, PriceMath::percentCents(PriceMath::units('1200'), 0));
        $this->assertSame(0, PriceMath::percentCents(PriceMath::units('1200'), PriceMath::units('100')));
    }

    public function test_percent_cents_refuses_values_outside_its_range(): void
    {
        foreach ([[-1, 0], [1, -1], [1, 1000001]] as [$units, $percent]) {
            try {
                PriceMath::percentCents($units, $percent);
                $this->fail("Accepted {$units}, {$percent}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_percent_of_the_largest_price_is_exact(): void
    {
        if (! function_exists('bcmul')) {
            $this->markTestSkipped('bcmath is needed to check this case.');
        }

        foreach ([333333, 1, 999999, 500000, 100000] as $percent) {
            // The exact product in centavos is units x (100 - p) / 10^8.
            $product = bcmul('999999999999999', (string) (1000000 - $percent));
            $whole = bcdiv($product, '100000000', 0);
            $rest = bcmod($product, '100000000');
            $expected = (int) (bccomp(bcmul($rest, '2'), '100000000') >= 0 ? bcadd($whole, '1') : $whole);

            $this->assertSame($expected, PriceMath::percentCents(999999999999999, $percent));
        }
    }

    public function test_rule_price_follows_the_derivation(): void
    {
        // All-Variations fixed carries the Variation's gap to the product price.
        $this->assertSame(110000, PriceMath::rulePrice('fixed', '900', '1200', '1000', true));
        $this->assertSame(70000, PriceMath::rulePrice('fixed', '900', '800', '1000', true));
        $this->assertSame(108000, PriceMath::rulePrice('percent', '10', '1200', '1000', true));
        $this->assertSame(72000, PriceMath::rulePrice('percent', '10', '800', '1000', true));
        $this->assertSame(108000, PriceMath::rulePrice('percent', '10', '1200', '1000', false));
        $this->assertSame(0, PriceMath::rulePrice('fixed', '100', '800', '1000', true));
        $this->assertSame(95000, PriceMath::rulePrice('fixed', '950', '1200', '1000', false));
        $this->assertSame(33334, PriceMath::rulePrice('fixed', '333.335', '1200', '1000', false));
        $this->assertSame(110000, PriceMath::rulePrice('fixed', 900, 1200, 1000, true));
    }

    public function test_rule_price_refuses_an_unknown_type(): void
    {
        $this->expectException(InvalidArgumentException::class);

        PriceMath::rulePrice('amount', '900', '1200', '1000', true);
    }

    public function test_a_float_is_refused_rather_than_truncated(): void
    {
        $calls = [
            'units(1.5)' => fn () => PriceMath::units(1.5),
            'units(0.1 + 0.2)' => fn () => PriceMath::units(0.1 + 0.2),
            'units(1200.0)' => fn () => PriceMath::units(1200.0),
            'units(null)' => fn () => PriceMath::units(null),
            'rulePrice value' => fn () => PriceMath::rulePrice('fixed', 900.5, '1200', '1000', true),
            'rulePrice regular' => fn () => PriceMath::rulePrice('percent', '10', 1200.5, '1000', true),
            'rulePrice product price' => fn () => PriceMath::rulePrice('fixed', '900', '1200', 1000.5, true),
            'cents' => fn () => PriceMath::cents(5050.5),
            'percentCents units' => fn () => PriceMath::percentCents(12000000.5, 100000),
            'percentCents percent' => fn () => PriceMath::percentCents(12000000, 100000.5),
            'format' => fn () => PriceMath::format(110000.5),
            'formatUnits' => fn () => PriceMath::formatUnits(12005000.5),
            'cents of a string' => fn () => PriceMath::cents('5050'),
        ];
        $expected = [
            'units(null)' => 'Expected a decimal string or an int, got null',
            'cents' => 'Expected an int, got float',
            'percentCents units' => 'Expected an int, got float',
            'percentCents percent' => 'Expected an int, got float',
            'format' => 'Expected an int, got float',
            'formatUnits' => 'Expected an int, got float',
            'cents of a string' => 'Expected an int, got string',
        ];

        foreach ($calls as $name => $call) {
            try {
                $call();
                $this->fail("Accepted {$name}");
            } catch (InvalidArgumentException $e) {
                $this->assertSame($expected[$name] ?? 'Expected a decimal string or an int, got float', $e->getMessage(), $name);
            }
        }

        $this->assertSame(15000, PriceMath::units('1.5'));
        $this->assertSame(10000, PriceMath::units(1));
        $this->assertSame(110000, PriceMath::rulePrice('fixed', 900, '1200', 1000, true));
        $this->assertSame(51, PriceMath::cents(5050));
    }

    public function test_plus_percent_of_rounds_once_to_units(): void
    {
        $this->assertSame(PriceMath::units('680'), PriceMath::plusPercentOf(PriceMath::units('620'), PriceMath::units('1200'), PriceMath::units('5')));
        // 0.0001 at 50% is 0.00005: half a unit, away from zero.
        $this->assertSame(1, PriceMath::plusPercentOf(0, 1, PriceMath::units('50')));
        $this->assertSame(0, PriceMath::plusPercentOf(0, 1, PriceMath::units('49.99')));
    }

    public function test_plus_percent_of_rounds_the_sum_not_each_part(): void
    {
        // 5 - 0.5 is 4.5, which rounds away from zero to 5; rounding the part first would give 4.
        $this->assertSame(5, PriceMath::plusPercentOf(5, -1, PriceMath::units('50')));
        $this->assertSame(-1, PriceMath::plusPercentOf(0, -1, PriceMath::units('50')));
        $this->assertSame(-5, PriceMath::plusPercentOf(-5, 1, PriceMath::units('50')));
        $this->assertSame(-5, PriceMath::plusPercentOf(-4, -1, PriceMath::units('50')));
    }

    public function test_plus_percent_of_is_exact_at_the_largest_price(): void
    {
        $max = PriceMath::units('99999999999.9999');

        $this->assertSame($max, PriceMath::plusPercentOf(0, $max, PriceMath::units('100')));
        $this->assertSame(PriceMath::units('99989999999.9999'), PriceMath::plusPercentOf(0, $max, PriceMath::units('99.99')));
        $this->assertSame(PriceMath::units('999989999999.9990'), PriceMath::plusPercentOf(0, $max, PriceMath::units('999.99')));
    }

    public function test_plus_percent_of_refuses_a_float_and_an_overflow(): void
    {
        foreach ([[1.0, 1, 1], [1, 1.0, 1], [1, 1, 1.0], [PHP_INT_MAX, 10000, 1000000], [1, PHP_INT_MAX, PHP_INT_MAX]] as [$base, $units, $percent]) {
            try {
                PriceMath::plusPercentOf($base, $units, $percent);
                $this->fail('Accepted '.var_export([$base, $units, $percent], true));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
