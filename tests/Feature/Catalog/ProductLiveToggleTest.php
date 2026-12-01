<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The Enabled switch has to reach the server.
 *
 * A control outside its form belongs to no form at all, and the browser leaves
 * it out of the submission entirely, unless it names the form with form="".
 * The symptom this guards against is the worst kind: the save succeeds, the
 * page returns with a success notice, and the product is still for sale,
 * because is_active never arrived and the controller had nothing to write.
 */
class ProductLiveToggleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Test Store']);
        $this->actingAs(User::factory()->create());
    }

    private function product(): Product
    {
        return Product::create([
            'store_id' => 1, 'name' => 'Strap', 'slug' => 'strap',
            'price' => 1000, 'is_active' => true,
        ]);
    }

    /** Every is_active control sits inside the product form, or names it. */
    public function test_the_enabled_switch_is_posted_with_the_product_form(): void
    {
        $html = $this->get(route('admin.products.edit', $this->product()))
            ->assertOk()
            ->getContent();

        $this->assertSame(1, preg_match('/<form[^>]*id="product-form"[^>]*>(.*?)<\/form>/s', $html, $form),
            'The product form should carry the id its Save buttons name.');
        preg_match_all('/<input[^>]*name="is_active"[^>]*>/', $form[1], $inside);
        $this->assertCount(2, $inside[0], 'Expected the hidden 0 and the switch inside the product form.');
        $this->assertMatchesRegularExpression('/type="hidden"[^>]*value="0"/', $inside[0][0]);
        $this->assertMatchesRegularExpression('/type="checkbox"[^>]*value="1"|value="1"[^>]*type="checkbox"/', $inside[0][1]);

        // Any is_active control outside the form must name it, or it is never sent.
        $outside = str_replace($form[0], '', $html);
        preg_match_all('/<input[^>]*name="is_active"[^>]*>/', $outside, $loose);
        foreach ($loose[0] as $input) {
            $this->assertStringContainsString('form="product-form"', $input, "An is_active control outside the form is not wired to it: {$input}");
        }
    }

    /** The server half, so a fix to the markup is not mistaken for a fix here. */
    public function test_posting_the_toggle_off_deactivates_the_product(): void
    {
        $product = $this->product();

        $this->put(route('admin.products.update', $product), [
            'store_id' => 1, 'name' => 'Strap', 'price' => 1000, 'is_active' => 0,
        ]);

        $this->assertFalse((bool) $product->fresh()->is_active);
    }
}
