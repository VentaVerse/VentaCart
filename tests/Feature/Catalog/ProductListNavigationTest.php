<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * What the product list can be asked.
 *
 * It answered exactly one question, "what exists, in creation order", over
 * ninety-four pages of Previous and Next. A packing desk asks what is nearly
 * out and what costs the most, and neither had a way in.
 */
class ProductListNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Test Store']);
        $this->actingAs(User::factory()->create());
    }

    private function make(string $name, float $price, int $qty): Product
    {
        return Product::create([
            'store_id' => 1, 'name' => $name, 'slug' => \Illuminate\Support\Str::slug($name),
            'sku' => strtoupper($name), 'price' => $price, 'quantity' => $qty,
        ]);
    }

    private function names($response): array
    {
        preg_match_all('/<tr data-product="\d+">.*?class="pname__name rowlink" href="[^"]*">([^<]+)</s', $response->getContent(), $m);

        return array_map('trim', $m[1]);
    }

    public function test_it_sorts_by_price(): void
    {
        $this->make('Cheap', 10, 5);
        $this->make('Dear', 900, 5);
        $this->make('Middle', 100, 5);

        $response = $this->get(route('admin.products.index', ['sort' => 'price', 'dir' => 'asc']))->assertOk();

        $this->assertSame(['Cheap', 'Middle', 'Dear'], $this->names($response));
    }

    public function test_it_sorts_by_stock_so_the_nearly_out_come_first(): void
    {
        $this->make('Plenty', 10, 500);
        $this->make('Gone', 10, 0);
        $this->make('Few', 10, 3);

        $response = $this->get(route('admin.products.index', ['sort' => 'stock', 'dir' => 'asc']))->assertOk();

        $this->assertSame(['Gone', 'Few', 'Plenty'], $this->names($response));
    }

    /**
     * An order-by taken from the querystring is a column name taken from a
     * stranger.
     */
    public function test_an_unknown_sort_is_ignored_rather_than_run(): void
    {
        $this->make('One', 10, 1);

        $this->get(route('admin.products.index', ['sort' => 'password', 'dir' => 'asc']))->assertOk();
        $this->get(route('admin.products.index', ['sort' => '(select 1)', 'dir' => 'asc']))->assertOk();
    }

    public function test_the_page_size_is_bounded(): void
    {
        for ($i = 0; $i < 25; $i++) {
            $this->make('P' . $i, 10, 1);
        }

        $this->assertCount(20, $this->names($this->get(route('admin.products.index'))->assertOk()));
        $this->assertCount(25, $this->names($this->get(route('admin.products.index', ['per' => 50]))->assertOk()));
        // Not a number a stranger chose: 100,000 rows is a denial of service
        // with a friendly name.
        $this->assertCount(20, $this->names($this->get(route('admin.products.index', ['per' => 100000]))->assertOk()));
        $this->assertCount(20, $this->names($this->get(route('admin.products.index', ['per' => 0]))->assertOk()));
    }

    public function test_the_pager_says_where_it_is_and_offers_the_page_sizes(): void
    {
        for ($i = 0; $i < 45; $i++) {
            $this->make('P' . $i, 10, 1);
        }

        $this->get(route('admin.products.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('Page 2 of 3')
            ->assertSee('rel="prev"', false)
            ->assertSee('rel="next"', false)
            ->assertSee('<select class="select select--row"', false)
            ->assertSee('name="per"', false);
    }

    public function test_the_sort_select_shows_the_sort_in_use(): void
    {
        $this->make('One', 10, 1);

        $html = $this->get(route('admin.products.index', ['sort' => 'price', 'dir' => 'asc']))
            ->assertOk()->getContent();

        $this->assertStringContainsString('<option value="price:asc" selected>Price, low to high</option>', $html);
        // The pair the form sends, so Filter keeps the sort even without the page's script.
        $this->assertStringContainsString('<input type="hidden" name="sort" value="price" data-sort-key>', $html);
        $this->assertStringContainsString('<input type="hidden" name="dir" value="asc" data-sort-dir>', $html);
    }

    public function test_an_unsorted_list_reads_newest_first(): void
    {
        $this->make('One', 10, 1);

        $this->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('<option value="created:desc" selected>Newest first</option>', false);
    }

    public function test_sorting_keeps_the_filters_it_was_given(): void
    {
        $this->make('Kept', 10, 1);

        $html = $this->get(route('admin.products.index', ['search' => 'Kept', 'sort' => 'price', 'dir' => 'asc']))
            ->assertOk()->getContent();

        $this->assertStringContainsString('search=Kept', $html);
    }
}
