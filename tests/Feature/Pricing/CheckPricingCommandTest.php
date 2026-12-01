<?php

namespace Tests\Feature\Pricing;

use App\Support\Pricing\PriceModels;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Pricing\Fixtures\PricedRules;
use Tests\Feature\Pricing\Fixtures\PricingRows;
use Tests\TestCase;

/** pricing:check reads for states the writers never produce, and changes nothing. */
class CheckPricingCommandTest extends TestCase
{
    use PricedRules;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPricedRules();
    }

    private function check(): array
    {
        $code = Artisan::call('pricing:check');

        return [$code, trim(Artisan::output())];
    }

    public function test_clean_data_passes(): void
    {
        PricingRows::group('Retail', true);
        $product = PricingRows::product();
        $this->special($product, 'fixed', '800');
        $this->discount($product, 'fixed', '900', null, 2);

        $this->assertSame([0, 'Pricing check passed.'], $this->check());
    }

    public function test_each_problem_is_named_by_product(): void
    {
        config(['pricing.special_end_required' => true]);
        $product = PricingRows::product('1000.00', 'DEMO-009');
        $this->special($product, 'fixed', '800', null, '2026-12-01', '2026-12-31');
        $this->special($product, 'fixed', '850', null, '2026-12-15', null);
        $this->discount($product, 'fixed', '900', null, 2);
        $this->discount($product, 'fixed', '950', null, 2);

        [$code, $output] = $this->check();

        $this->assertSame(1, $code);
        $this->assertStringContainsString('No customer group is the default.', $output);
        $this->assertStringContainsString('DEMO-009 has 2 discounts with the same Variation, group and minimum quantity.', $output);
        $this->assertStringContainsString('DEMO-009 has 2 specials with the same Variation and group in overlapping windows.', $output);
        $this->assertStringContainsString('DEMO-009 has a special with no end date.', $output);
    }

    public function test_a_rule_for_a_missing_group_or_another_products_variation_is_named(): void
    {
        PricingRows::group('Retail', true);
        $product = PricingRows::product('1000.00', 'DEMO-010');
        $foreign = PricingRows::variation(PricingRows::product('1000.00', 'DEMO-011'), '1000.00', sku: 'DEMO-011-RED');
        // Rows only a write past the keys leaves: SQLite checks deferred keys at a commit the
        // test never makes.
        DB::getDriverName() === 'sqlite' ? DB::statement('PRAGMA defer_foreign_keys = ON') : Schema::disableForeignKeyConstraints();
        PriceModels::model('product_discount')::create(['product_id' => $product, 'customer_group_id' => 999999, 'min_quantity' => 1, 'price_type' => 'fixed', 'value' => '900']);
        PriceModels::model('product_special')::create(['product_id' => $product, 'variation_id' => $foreign, 'price_type' => 'fixed', 'value' => '900', 'ends_at' => '2026-12-31']);
        if (DB::getDriverName() !== 'sqlite') {
            Schema::enableForeignKeyConstraints();
        }

        [$code, $output] = $this->check();

        $this->assertSame(1, $code);
        $this->assertStringContainsString('DEMO-010 has a special or discount for a customer group that does not exist.', $output);
        $this->assertStringContainsString('DEMO-010 has a special or discount for a Variation of another product.', $output);
    }

    public function test_zero_prices_are_counted_only_when_they_are_not_allowed(): void
    {
        PricingRows::group('Retail', true);
        PricingRows::product('0.00');

        $this->assertSame(0, $this->check()[0]);

        config(['pricing.allow_zero_price' => false]);
        $this->assertStringContainsString('1 products and 0 Variations are priced 0', $this->check()[1]);
    }
}
