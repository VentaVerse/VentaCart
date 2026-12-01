<?php

namespace Tests\Feature\Pricing;

use App\Support\Pricing\Http\PricingForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\Feature\Pricing\Fixtures\PricedRules;
use Tests\Feature\Pricing\Fixtures\PricingRows;
use Tests\TestCase;

/** The tab's shape: what it posts as writer rows, what it draws, and the price summary. */
class PricingFormTest extends TestCase
{
    use PricedRules;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPricedRules();
        config(['pricing.special_end_required' => true]);
    }

    private function form(): PricingForm
    {
        return app(PricingForm::class);
    }

    public function test_blank_rows_are_dropped_and_each_row_keeps_its_posted_key(): void
    {
        $request = Request::create('/', 'POST', [
            PricingForm::MARKER => '1',
            'specials' => [
                4 => ['price_type' => 'fixed', 'value' => '', 'customer_group_id' => '', 'starts_date' => '', 'ends_date' => ''],
                7 => ['price_type' => 'fixed', 'value' => '800', 'ends_date' => '2026-12-31', 'ends_time' => '21:30', 'extra' => 'x'],
            ],
        ]);

        $payload = PricingForm::payload($request);

        $this->assertSame([7], array_keys($payload['specials']));
        $this->assertArrayNotHasKey('extra', $payload['specials'][7]);
        $this->assertSame([], $payload['discounts'], 'The marker replaces a list that was not sent with no rows.');
        $this->assertSame('2026-12-31 21:30', PricingForm::writerRows('specials', $payload['specials'])[0]['ends_at']);
    }

    public function test_check_keys_errors_by_the_posted_row(): void
    {
        $errors = $this->form()->check([
            'specials' => [3 => ['price_type' => 'fixed', 'value' => '800', 'starts_date' => '', 'starts_time' => '09:00', 'ends_date' => '', 'ends_time' => '']],
            'discounts' => 'not a list',
        ], 0);

        $this->assertSame(['Enter a date for this time.'], $errors['specials.3.starts_at']);
        $this->assertSame(['An end date is required.'], $errors['specials.3.ends_at']);
        $this->assertSame(['The rows could not be read. Reload the page and enter them again.'], $errors['discounts']);
        $this->assertSame(['specials.9.value' => ['x']], PricingForm::rekey(['specials.0.value' => ['x']], ['specials' => [9 => []]]));
    }

    public function test_stored_rows_draw_as_the_boxes_post_them(): void
    {
        $product = PricingRows::product('1000.00');
        $group = PricingRows::group('Reseller');
        $this->special($product, 'fixed', '800.5', null, '2026-12-01', '2026-12-31 21:30', $group);
        $this->discount($product, 'percent', '10', null, 5);
        $this->travelTo($this->pricedAt());

        $built = $this->form()->build($this->productModel($product), null);

        $this->assertSame([
            'id' => $built['specials'][0]['id'], 'variation_id' => '', 'customer_group_id' => (string) $group,
            'price_type' => 'fixed', 'value' => '800.50', 'starts_date' => '2026-12-01', 'starts_time' => '',
            'ends_date' => '2026-12-31', 'ends_time' => '21:30', 'status' => ['state' => 'info', 'text' => 'Starts Dec 1, 2026'],
        ], $built['specials'][0]);
        $this->assertSame('10', $built['discounts'][0]['value']);
        $this->assertSame('5', $built['discounts'][0]['min_quantity']);
        $this->assertSame([(string) $group => 'Reseller'], $built['groups']);
        $this->assertSame('Asia/Manila', $built['timezone']);
        $this->assertSame(PricingForm::was($built['was']), $this->form()->storedDigests($product));
    }

    public function test_a_row_posted_back_unchanged_digests_as_drawn(): void
    {
        $product = PricingRows::product('1000.00');
        $this->discount($product, 'fixed', '900', null, 2);
        $stored = $this->form()->storedRows('discounts', $product);
        $posted = PricingForm::rows('discounts', array_map(fn (array $row) => array_diff_key($row, ['id' => 1]), $stored));

        $this->assertSame(PricingForm::digest('discounts', $stored), PricingForm::digest('discounts', $posted));
    }

    public function test_the_summary_prices_each_group_at_each_quantity(): void
    {
        $product = PricingRows::product('1000.00');
        $retail = PricingRows::group('Retail', true);
        $reseller = PricingRows::group('Reseller');
        $this->discount($product, 'fixed', '900', $reseller);
        $this->discount($product, 'percent', '20', $reseller, 10);

        $summary = $this->form()->build($this->productModel($product), null)['summary'];

        $this->assertSame(['Price'], $summary['columns']);
        $this->assertSame(['regular', 'Retail', 'Reseller', 'Reseller, 10 or more'], array_column($summary['rows'], 'key'));
        $this->assertSame(
            [10000000, 10000000, 9000000, 8000000],
            array_map(fn (array $row) => $row['cells'][0]['price'], $summary['rows']),
        );
        $this->assertSame('discount', $summary['rows'][3]['cells'][0]['source']);
        $this->assertNotNull($retail);

        config(['pricing.summary.cells' => 2]);
        $this->assertTrue($this->form()->build($this->productModel($product), null)['summary']['tooMany']);
    }

    public function test_a_column_per_variation_a_buyer_can_choose(): void
    {
        $product = PricingRows::product('1000.00');
        PricingRows::variation($product, '1000.00', true, 'DEMO-001-RED');
        $off = PricingRows::variation($product, '1200.00', false, 'DEMO-001-BLUE');

        $built = $this->form()->build($this->productModel($product), null);

        $this->assertSame(['DEMO-001-RED'], $built['summary']['columns']);
        $this->assertSame(['DEMO-001-RED', 'DEMO-001-BLUE'], array_values($built['variations']));
        $this->assertArrayHasKey((string) $off, $built['variations']);
    }
}
