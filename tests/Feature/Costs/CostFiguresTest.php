<?php

namespace Tests\Feature\Costs;

use App\Support\Costs\CostFigures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Costs\Fixtures\CostRows;
use Tests\TestCase;

/** The figures under the cost fields, worked out on integer units from saved or posted values. */
class CostFiguresTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_worked_example(): void
    {
        $this->assertSame(
            ['unit' => '₱680.00', 'profit' => '₱520.00', 'margin' => '43.3%', 'markup' => '76.5%'],
            CostFigures::figures('1200.00', '680.0000', '₱'),
        );
    }

    public function test_no_cost_reads_no_cost_in_each(): void
    {
        $this->assertSame(
            ['unit' => 'no cost', 'profit' => 'no cost', 'margin' => 'no cost', 'markup' => 'no cost'],
            CostFigures::figures('1200.00', null),
        );
    }

    public function test_a_price_of_zero_leaves_a_dash(): void
    {
        $this->assertSame(['unit' => '680.00', 'profit' => '-', 'margin' => '-', 'markup' => '-'], CostFigures::figures('0.00', '680.0000'));
    }

    public function test_a_loss_is_negative_and_large_amounts_are_grouped(): void
    {
        $this->assertSame(
            ['unit' => '$1,250.00', 'profit' => '-$250.00', 'margin' => '-25.0%', 'markup' => '-20.0%'],
            CostFigures::figures('1000.00', '1250.0000', '$'),
        );
        $this->assertSame('₱1,234,567.89', CostFigures::asMoney(12345678900, '₱'));
    }

    public function test_percents_round_half_away_from_zero(): void
    {
        // 1/8 is 12.5%, and 0.0625% of a price rounds to 0.1%.
        $this->assertSame('12.5%', CostFigures::figures('8.00', '7.0000')['margin']);
        $this->assertSame('0.1%', CostFigures::figures('1600.00', '1599.0000')['margin']);
        $this->assertSame('-0.1%', CostFigures::figures('1600.00', '1601.0000')['margin']);
    }

    public function test_shown_reads_the_saved_values(): void
    {
        $product = CostRows::model('product', CostRows::product('1200.00', ['cost_amount' => '600', 'cost_percentage' => '5', 'cost_additional' => '20']));

        $this->assertSame('680.00', CostFigures::shown($product, null)['unit']);
        $this->assertSame('no cost', CostFigures::shown(null, null)['unit']);
    }

    public function test_shown_after_a_refused_save_reads_the_posted_values(): void
    {
        $product = CostRows::model('product', CostRows::product('1200.00', ['cost_amount' => '600']));

        // The same values as stored: the saved figures.
        $this->assertSame('600.00', CostFigures::shown($product, ['price' => '1200', 'cost_amount' => '600.00'])['unit']);
        // Changed values: worked out from the post.
        $this->assertSame('₱680.00', CostFigures::shown($product, ['price' => '1200', 'cost_amount' => '600', 'cost_percentage' => '5', 'cost_additional' => '20'], '₱')['unit']);
        // A typed 0 is no cost.
        $this->assertSame('no cost', CostFigures::shown($product, ['price' => '1200', 'cost_amount' => '0', 'cost_percentage' => '', 'cost_additional' => ''])['unit']);
        // Text that is not a plain number hides the figures.
        $this->assertNull(CostFigures::shown($product, ['price' => '1200', 'cost_amount' => '1,200']));
        $this->assertNull(CostFigures::shown($product, ['price' => 'abc', 'cost_amount' => '600']));
    }
}
