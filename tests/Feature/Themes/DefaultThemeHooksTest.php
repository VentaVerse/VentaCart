<?php

namespace Tests\Feature\Themes;

use App\Models\Cart;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Setting;
use App\Services\ExtensionManager;
use App\Services\ThemeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Extensions\SampleExtension\Catalog\SampleCardLines;
use Tests\Support\UsesSampleExtension;
use Tests\TestCase;

/** The theme VentaCart ships with draws what extensions add, and nothing when there is no extension. */
class DefaultThemeHooksTest extends TestCase
{
    use RefreshDatabase;
    use UsesSampleExtension;

    protected bool $installsSampleTheme = false;

    private Category $category;

    /** @var list<Product> */
    private array $products = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (! is_dir(resource_path('themes/default'))) {
            $this->markTestSkipped('The default theme is not here.');
        }
        config(['themes.bundled' => 'default']);
        app(ExtensionManager::class)->install(ThemeService::registryName('default'));
        app()->forgetInstance(ExtensionManager::class);
        Setting::updateOrCreate(['group' => 'identity', 'key' => 'active_theme'], ['value' => 'default']);
        app(ThemeService::class)->clearCache();
        $this->withoutVite();

        $this->category = Category::create(['store_id' => 1, 'name' => 'Mugs', 'slug' => 'mugs', 'is_active' => true]);
        foreach (['DEMO-001' => 'Demo mug', 'OTHER-1' => 'Plain mug', 'DEMO-002' => 'Demo cup'] as $sku => $name) {
            $product = Product::create([
                'store_id' => 1, 'name' => $name, 'slug' => strtolower($sku), 'sku' => $sku,
                'price' => 500, 'quantity' => 20, 'is_active' => true,
            ]);
            $product->categories()->attach($this->category->id);
            $this->products[] = $product;
        }
    }

    private function signInWithCart(): void
    {
        $customer = Customer::create([
            'store_id' => 1, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz',
            'email' => 'juan@example.test', 'password' => bcrypt('secret'),
        ]);
        $this->actingAs($customer, 'customer');
        $cart = Cart::create(['store_id' => 1, 'customer_id' => $customer->id]);
        foreach ($this->products as $product) {
            $cart->items()->create(['product_id' => $product->id, 'name' => $product->name, 'price' => 500, 'quantity' => 1]);
        }
    }

    public function test_the_cart_draws_the_groups(): void
    {
        $this->installSampleExtension();
        $this->signInWithCart();

        $this->get(route('cart.index'))->assertOk()
            ->assertSee('class="cart-group"', false)
            ->assertSee('demo-store')
            ->assertDontSee('x-for="line in activeLines"', false);
    }

    public function test_the_cart_without_groups_is_the_plain_list(): void
    {
        $this->signInWithCart();

        $this->get(route('cart.index'))->assertOk()
            ->assertSee('x-for="line in activeLines"', false)
            ->assertDontSee('x-for="group in shownGroups()"', false);
    }

    public function test_cards_draw_the_lines_read_once_for_the_list(): void
    {
        $this->installSampleExtension();
        SampleCardLines::$calls = 0;

        $html = $this->get(route('category.show', $this->category->slug))->assertOk()->getContent();

        $this->assertSame(1, SampleCardLines::$calls);
        $this->assertSame(3, substr_count($html, '<div class="card__ext"><div class="card__ext-line" data-ext="sample-extension">Sold by Demo Shop</div></div>'));
        $this->assertMatchesRegularExpression('/card-title.*?card__ext.*?class="price"/s', $html, 'Under the name, before the price.');
    }

    public function test_the_product_page_draws_both_panels(): void
    {
        $this->installSampleExtension();

        $this->get(route('product.show', $this->products[0]->slug))->assertOk()
            ->assertSeeInOrder([
                '<meta name="sample-panel"',
                'id="buy"',
                '<div class="product__ext product__ext--buy">Sold by Demo Shop</div>',
                '<div class="wrap product__ext product__ext--details"><section data-sample-details>',
            ], false);
    }

    public function test_without_an_extension_cards_and_product_page_have_no_trace(): void
    {
        $this->get(route('category.show', $this->category->slug))->assertOk()->assertDontSee('card__ext', false);
        $this->get(route('product.show', $this->products[0]->slug))->assertOk()->assertDontSee('product__ext', false);
    }
}
