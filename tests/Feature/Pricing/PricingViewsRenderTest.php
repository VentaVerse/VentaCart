<?php

namespace Tests\Feature\Pricing;

use App\Support\Pricing\Http\PricingForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\Feature\Pricing\Fixtures\PricedRules;
use Tests\Feature\Pricing\Fixtures\PricingRows;
use Tests\TestCase;

/** The shared tab views draw from PricingForm::build() alone, with the admin UI kit's parts. */
class PricingViewsRenderTest extends TestCase
{
    use PricedRules;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPricedRules();
    }

    private function render(array $pricing, bool $editable = true, array $errors = []): string
    {
        $bag = new ViewErrorBag;
        $bag->put('default', new MessageBag($errors));

        return view('pricing::tab', [
            'pricing' => $pricing, 'editable' => $editable, 'cameBack' => $errors !== [], 'symbol' => '$', 'errors' => $bag,
        ])->render();
    }

    public function test_an_editable_tab_carries_its_marker_digest_and_spare_rows(): void
    {
        $product = PricingRows::product('1000.00');
        PricingRows::group('Retail', true);
        $this->discount($product, 'fixed', '900', null, 3);
        $pricing = app(PricingForm::class)->build($this->productModel($product), null);

        $html = $this->render($pricing);

        $this->assertStringContainsString('name="'.PricingForm::MARKER.'"', $html);
        $this->assertStringContainsString('value="'.$pricing['was'].'"', $html);
        $this->assertStringContainsString('name="discounts[0][min_quantity]"', $html);
        $this->assertStringContainsString('name="discounts[1][min_quantity]"', $html, 'the spare row');
        $this->assertStringContainsString('name="specials[0][ends_date]"', $html);
        $this->assertStringContainsString('data-price-template', $html);
        $this->assertStringContainsString('data-pays="Retail, 3 or more"', $html);
        $this->assertStringNotContainsString('data-pricing-locked', $html);
    }

    public function test_a_read_only_tab_is_a_disabled_fieldset_without_a_marker(): void
    {
        $html = $this->render(app(PricingForm::class)->build(null, null), false);

        $this->assertMatchesRegularExpression('/<fieldset class="pform-lock"\s+disabled/', $html);
        $this->assertStringContainsString('data-pricing-locked', $html);
        $this->assertStringNotContainsString('name="'.PricingForm::MARKER.'"', $html);
        $this->assertStringContainsString('Nothing to show yet', $html);
        $this->assertStringNotContainsString('Save the product to see what each customer group pays.', $html);
    }

    public function test_a_refused_row_shows_its_message_and_a_deleted_group_stays_named(): void
    {
        $product = PricingRows::product('1000.00');
        $pricing = app(PricingForm::class)->build($this->productModel($product), [
            PricingForm::MARKER => '1',
            'discounts' => [2 => ['customer_group_id' => '987', 'min_quantity' => '0', 'price_type' => 'fixed', 'value' => '9']],
        ]);

        $html = $this->render($pricing, true, ['discounts.2.min_quantity' => ['The min quantity field must be at least 1.']]);

        $this->assertStringContainsString('(deleted group #987)', $html);
        $this->assertStringContainsString('<input type="hidden" name="discounts[2][customer_group_id]" value="987">', $html);
        $this->assertStringContainsString('The min quantity field must be at least 1.', $html);
        $this->assertStringContainsString('data-price-note', $html);
    }
}
