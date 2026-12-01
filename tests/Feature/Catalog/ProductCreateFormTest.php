<?php

namespace Tests\Feature\Catalog;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * "Add product" opens the full product form, and saving that form creates
 * the product with everything filled in on it, then lands on its edit page.
 * A brand is optional and is chosen on the form, like any other field.
 */
class ProductCreateFormTest extends TestCase
{
    use RefreshDatabase;

    private const IMAGE = 'media/products/demo-001.jpg';

    protected function setUp(): void
    {
        parent::setUp();
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
        Storage::fake('public');
        Storage::disk('public')->put(self::IMAGE, 'bytes');
        $this->actingAs(User::factory()->create());
    }

    public function test_add_product_links_to_the_create_form(): void
    {
        $this->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('href="' . route('admin.products.create') . '"', false)
            ->assertDontSee('open-product-modal', false);
    }

    public function test_the_empty_list_offers_the_create_form_once(): void
    {
        $html = $this->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('No products yet')
            ->getContent();

        // On first use the empty state's button is the page's one primary,
        // so the header draws none.
        $this->assertSame(1, substr_count($html, 'href="' . route('admin.products.create') . '"'));
    }

    public function test_the_create_form_renders(): void
    {
        $this->get(route('admin.products.create'))
            ->assertOk()
            ->assertSee('name="images_json"', false)
            ->assertSee('name="brand_id"', false);
    }

    public function test_the_quick_create_endpoint_is_gone(): void
    {
        $this->assertFalse(Route::has('admin.products.quick-create'));
    }

    public function test_saving_the_create_form_lands_on_the_new_products_edit_page(): void
    {
        $response = $this->post(route('admin.products.store'), [
            'store_id' => 1,
            'name' => 'Demo Product',
            'price' => 100,
            'is_active' => '1',
        ]);

        $product = Product::where('name', 'Demo Product')->firstOrFail();

        $response->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.products.edit', $product))
            ->assertSessionHas('success', 'Product created successfully.');

        $this->assertNull($product->brand_id);
    }

    public function test_everything_on_the_form_is_saved_on_create(): void
    {
        $brand = Brand::create(['store_id' => 1, 'name' => 'Demo Brand', 'slug' => 'demo-brand', 'is_active' => true]);
        $category = Category::create(['store_id' => 1, 'name' => 'Phones', 'slug' => 'phones', 'is_active' => true]);

        $response = $this->post(route('admin.products.store'), [
            'store_id' => 1,
            'name' => 'Demo Product',
            'brand_id' => $brand->id,
            'price' => 100,
            'is_active' => '1',
            'category_ids' => [$category->id],
            'images_json' => json_encode([['path' => self::IMAGE, 'url' => '/storage/' . self::IMAGE]]),
            'variant_types' => [['name' => 'Color', 'values' => ['Red', 'Blue']]],
            'variants' => [
                ['sku' => 'DEMO-001-R', 'value_keys' => ['0_0'], 'modifier_sign' => '+', 'modifier_amount' => '0.00', 'quantity' => 2, 'is_active' => '1'],
                ['sku' => 'DEMO-001-B', 'value_keys' => ['0_1'], 'modifier_sign' => '+', 'modifier_amount' => '5.00', 'quantity' => 3, 'is_active' => '1'],
            ],
            'specials' => [
                ['price_type' => 'fixed', 'value' => '90', 'date_start' => now()->toDateString(), 'date_end' => now()->addWeek()->toDateString()],
            ],
            'discounts' => [
                ['customer_group_id' => '', 'quantity' => 5, 'price_type' => 'percent', 'value' => '10'],
            ],
        ]);

        $product = Product::where('name', 'Demo Product')->firstOrFail();

        $response->assertSessionHasNoErrors()->assertRedirect(route('admin.products.edit', $product));

        $this->assertSame($brand->id, $product->brand_id);
        $this->assertSame(self::IMAGE, $product->image);
        $this->assertSame([$category->id], $product->categories()->pluck('categories.id')->all());
        $this->assertTrue((bool) $product->has_variants);
        $this->assertEqualsCanonicalizing(['DEMO-001-R', 'DEMO-001-B'], $product->variants()->pluck('sku')->all());
        $this->assertSame(5, (int) $product->quantity);
        $this->assertSame(1, $product->specials()->count());
        $this->assertSame(1, $product->discounts()->count());
    }

    public function test_a_refused_create_keeps_the_chosen_brand_name(): void
    {
        $brand = Brand::create(['store_id' => 1, 'name' => 'Demo Brand', 'slug' => 'demo-brand', 'is_active' => true]);

        $this->from(route('admin.products.create'))
            ->post(route('admin.products.store'), ['store_id' => 1, 'name' => '', 'brand_id' => $brand->id])
            ->assertSessionHasErrors('name');

        $this->followingRedirects()
            ->from(route('admin.products.create'))
            ->post(route('admin.products.store'), ['store_id' => 1, 'name' => '', 'brand_id' => $brand->id])
            ->assertOk()
            ->assertSee("selectedId: '" . $brand->id . "'", false)
            ->assertSee("selectedName: 'Demo Brand'", false);
    }
}
