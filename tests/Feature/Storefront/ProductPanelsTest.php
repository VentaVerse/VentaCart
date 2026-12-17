<?php

namespace Tests\Feature\Storefront;

use App\Models\Product;
use App\Support\ProductCardLines;
use App\Support\ProductPanels;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;
use Tests\Support\UsesSampleExtension;
use Tests\TestCase;

/**
 * Fragments extensions add to the product page, drawn by the theme in two
 * fixed places. The sample theme draws both.
 */
class ProductPanelsTest extends TestCase
{
    use RefreshDatabase;
    use UsesSampleExtension;

    private function product(): Product
    {
        return Product::create([
            'store_id' => 1, 'name' => 'Demo mug', 'slug' => 'demo-mug', 'sku' => 'DEMO-001',
            'price' => 500, 'quantity' => 20, 'is_active' => true,
        ]);
    }

    /** A view that fails after it opened a section and a pushed block. */
    private function failingView(): Htmlable
    {
        return new class implements Htmlable
        {
            public function toHtml(): string
            {
                return Blade::render('@push("head") <i></i> @section("title") @php throw new \RuntimeException("panel view broke"); @endphp');
            }
        };
    }

    public function test_without_registrations_nothing_is_drawn(): void
    {
        $this->assertFalse(ProductPanels::has(ProductPanels::BUY_AFTER));
        $this->assertTrue(ProductPanels::render(ProductPanels::BUY_AFTER, $this->product())->isEmpty());
    }

    public function test_both_places_draw_on_the_product_page_and_go_with_the_extension(): void
    {
        $product = $this->product();
        $this->installSampleExtension();

        $this->get(route('product.show', $product->slug))->assertOk()
            ->assertSeeInOrder(['ADD TO CART', 'Sold by Demo Shop', 'DESCRIPTION', 'Demo mug ships from Demo City.'], false);

        $this->switchOffSampleExtension();

        $this->get(route('product.show', $product->slug))->assertOk()
            ->assertDontSee('Sold by Demo Shop')
            ->assertDontSee('data-sample-details', false);
    }

    public function test_fragments_join_in_the_order_added_and_only_an_htmlable_is_markup(): void
    {
        ProductPanels::add(ProductPanels::BUY_AFTER, fn (Product $p) => "Sold by <script>alert('{$p->name}')</script>");
        ProductPanels::add(ProductPanels::BUY_AFTER, fn () => null);
        ProductPanels::add(ProductPanels::BUY_AFTER, fn () => 42);
        ProductPanels::add(ProductPanels::BUY_AFTER, fn () => new HtmlString('<b>Ships tomorrow</b>'));

        $this->assertSame(
            'Sold by &lt;script&gt;alert(&#039;Demo mug&#039;)&lt;/script&gt;<b>Ships tomorrow</b>',
            ProductPanels::render(ProductPanels::BUY_AFTER, $this->product())->toHtml(),
        );
        $this->assertTrue(ProductPanels::render(ProductPanels::DETAILS_AFTER, $this->product2())->isEmpty());
    }

    private function product2(): Product
    {
        return (new Product())->forceFill(['id' => 2, 'name' => 'Demo cup']);
    }

    public function test_an_unknown_slot_is_refused_and_logged(): void
    {
        Log::spy();
        ProductPanels::add('product.nowhere', fn () => 'x');

        Log::shouldHaveReceived('warning')->once();
        $this->assertFalse(ProductPanels::has('product.nowhere'));
    }

    public function test_a_panel_that_fails_is_reported_and_the_rest_of_the_page_still_draws(): void
    {
        Exceptions::fake();
        $product = $this->product();
        ProductPanels::add(ProductPanels::BUY_AFTER, fn () => throw new \RuntimeException('panel broke'));
        ProductPanels::add(ProductPanels::BUY_AFTER, fn () => $this->failingView());
        ProductPanels::add(ProductPanels::BUY_AFTER, fn () => new HtmlString('<b data-still-here>Ships tomorrow</b>'));

        $html = $this->get(route('product.show', $product->slug))->assertOk()->getContent();

        $this->assertStringContainsString('data-still-here', $html);
        $this->assertStringContainsString('DESCRIPTION', $html, 'What comes after the panel draws.');
        $this->assertStringContainsString('</html>', $html, 'The layout around it draws.');
        $this->assertStringContainsString('application/ld+json', $html, 'What the page itself pushed to the head is kept.');
        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'panel broke');
        Exceptions::assertReportedCount(2);
    }

    public function test_a_card_line_whose_view_fails_leaves_the_other_lines(): void
    {
        Exceptions::fake();
        $product = $this->product();
        ProductCardLines::add('broken', fn () => [$product->id => $this->failingView()]);
        ProductCardLines::add('works', fn () => [$product->id => 'Ships from Demo City']);

        $this->assertSame(
            '<div class="card__ext-line" data-ext="works">Ships from Demo City</div>',
            ProductCardLines::for([$product])[$product->id]->toHtml(),
        );
        Exceptions::assertReportedCount(1);
    }
}
