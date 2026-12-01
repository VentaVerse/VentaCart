<?php

namespace Tests\Feature\Costs;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\Feature\Costs\Fixtures\CostRows;
use Tests\TestCase;

/** The shared cost fields partial draws from the product alone, with the admin UI kit's parts. */
class CostViewsRenderTest extends TestCase
{
    use RefreshDatabase;

    private function render(?int $product, bool $hasVariations = false, bool $editable = true, array $errors = [], array $old = []): string
    {
        $bag = new ViewErrorBag;
        $bag->put('default', new MessageBag($errors));
        // The kit's parts read the shared error bag, as a page's do.
        view()->share('errors', $bag);
        if ($old !== []) {
            session()->flashInput($old);
            request()->setLaravelSession(session()->driver());
        }

        return view('costs::fields', [
            'product' => $product === null ? null : CostRows::model('product', $product),
            'symbol' => '₱', 'hasVariations' => $hasVariations, 'editable' => $editable,
            'cameBack' => $errors !== [], 'errors' => $bag,
        ])->render();
    }

    public function test_the_three_inputs_show_their_stored_values_and_the_figures(): void
    {
        $html = $this->render(CostRows::product('1200.00', ['cost_amount' => '600', 'cost_percentage' => '5', 'cost_additional' => '12.345']));

        $this->assertStringContainsString('name="cost_amount"', $html);
        $this->assertStringContainsString('value="600.00"', $html);
        $this->assertStringContainsString('value="5.00"', $html);
        $this->assertStringContainsString('value="12.345"', $html);
        $this->assertStringContainsString('placeholder="no cost"', $html);
        $this->assertStringContainsString('inputmode="decimal"', $html);
        $this->assertStringContainsString('Shipping from the supplier and the like, per unit.', $html);
        $this->assertStringContainsString('data-cost-figures', $html);
        // 600 + 60 + 12.345
        $this->assertStringContainsString('₱672.35', $html);
        $this->assertMatchesRegularExpression('/<p class="note span-all" data-variation-cost-note\s+hidden/', $html);
        $this->assertStringNotContainsString('disabled', $html);
    }

    public function test_a_new_product_reads_no_cost(): void
    {
        $html = $this->render(null);

        $this->assertSame(4, substr_count($html, '>no cost</dd>'));
    }

    public function test_with_variations_the_boxes_are_hidden_and_disabled_and_the_note_shows(): void
    {
        $html = $this->render(CostRows::product(), true);

        $this->assertMatchesRegularExpression('/<div data-own-cost\s+hidden/', $html);
        $this->assertSame(3, preg_match_all('/<input[^>]+name="cost_[a-z]+"[^>]+disabled/', $html));
        $this->assertMatchesRegularExpression('/<p class="note span-all" data-variation-cost-note\s*>Each Variation has its own cost, on the Variations tab.<\/p>/', $html);
    }

    public function test_without_editable_the_boxes_are_read_only(): void
    {
        $html = $this->render(CostRows::product(), false, false);

        $this->assertSame(3, preg_match_all('/<input[^>]+name="cost_[a-z]+"[^>]+readonly/', $html));
    }

    public function test_a_refused_save_shows_the_posted_values_and_its_error(): void
    {
        $html = $this->render(
            CostRows::product('1200.00'),
            errors: ['cost_percentage' => ['Cost % cannot be above 100.']],
            old: ['price' => '1200', 'cost_amount' => '600', 'cost_percentage' => '101', 'cost_additional' => ''],
        );

        $this->assertStringContainsString('value="101"', $html);
        $this->assertStringContainsString('Cost % cannot be above 100.', $html);
        $this->assertStringContainsString('aria-invalid="true"', $html);
        // 600 + 101% of 1200: the figures follow what the boxes hold.
        $this->assertStringContainsString('₱1,812.00', $html);
    }
}
