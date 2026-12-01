<?php

namespace Tests\Feature\Costs;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Costs\Fixtures\CostRows;
use Tests\TestCase;

/** costs:check lists stored unit costs that drifted from their inputs; --fix recomputes them. */
class CheckCostsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_catalog_in_step_passes(): void
    {
        CostRows::product('1000.00', ['cost_amount' => '600']);

        $this->artisan('costs:check')
            ->expectsOutput('Every unit cost matches its inputs.')
            ->assertSuccessful();
    }

    public function test_drift_is_listed_and_fails_until_fixed(): void
    {
        $plain = CostRows::product('1000.00', ['cost_percentage' => '10'], 'DEMO-001');
        CostRows::setPrice('product', $plain, '2000.00');
        $varied = CostRows::product('1000.00', ['cost_amount' => '600'], 'DEMO-002');
        $red = CostRows::variation($varied, '1000.00', ['cost_percentage' => '10'], 'DEMO-002-RED');
        CostRows::setPrice('variation', $red, '1500.00');

        $this->artisan('costs:check')
            ->expectsOutput('DEMO-001: unit_cost is 100.0000, should be 200.0000')
            ->expectsOutput('DEMO-002: cost_amount is 600.0000, should be empty; unit_cost is 600.0000, should be empty')
            ->expectsOutput('DEMO-002-RED (Variation of DEMO-002): unit_cost is 100.0000, should be 150.0000')
            ->expectsOutput('3 rows differ. Run with --fix to recompute them.')
            ->assertFailed();

        $this->artisan('costs:check --fix')->expectsOutput('3 rows recomputed.')->assertSuccessful();

        $this->assertSame('200.0000', CostRows::model('product', $plain)->unit_cost);
        $this->assertNull(CostRows::model('product', $varied)->unit_cost);
        $this->assertSame('150.0000', CostRows::model('variation', $red)->unit_cost);
        $this->artisan('costs:check')->expectsOutput('Every unit cost matches its inputs.')->assertSuccessful();
    }
}
