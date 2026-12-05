<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Models\Store;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The tag list and the tag page, drawn with the admin UI kit: the header with New tag, the
 * search, the table with each tag's slug, product count and menu, the pager and the empty
 * states; then the record with its Details, Save in the header, and Delete in
 * the header's overflow menu. The writes are the same as before.
 */
class TagListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Test Store']);
        $this->actingAs(User::factory()->create());
    }

    private function tag(string $name): Tag
    {
        return Tag::create(['name' => $name, 'slug' => Str::slug($name)]);
    }

    private function product(string $sku): Product
    {
        return Product::create(['store_id' => 1, 'name' => 'Demo ' . $sku, 'slug' => Str::slug('demo ' . $sku), 'sku' => $sku, 'price' => 10]);
    }

    public function test_the_header_offers_new_tag_and_the_tool_row_searches(): void
    {
        $this->tag('Bestseller');

        $html = $this->get(route('admin.tags.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">Tags</h1>', $html);
        $this->assertStringContainsString('<p class="phead__line">1 tag.</p>', $html);
        $this->assertMatchesRegularExpression(
            '/<div class="phead__acts">\s*<a href="' . preg_quote(route('admin.tags.create'), '/') . '" class="btn btn--primary">.*?New tag\s*<\/a>/s',
            $html,
        );
        $this->assertStringContainsString('<input class="input" type="search" name="search" value="" placeholder="Tag name"', $html);
        $this->assertStringNotContainsString('Clear search', $html);
        $this->assertStringNotContainsString('data-row-check', $html);
        // The older frame's pieces are gone.
        $this->assertStringNotContainsString('v-head', $html);
        $this->assertStringNotContainsString('v-table', $html);
    }

    public function test_rows_show_the_slug_the_product_count_and_a_menu_that_deletes_behind_a_confirm(): void
    {
        $bestseller = $this->tag('Bestseller');
        $gift = $this->tag('Gift idea');
        foreach (['DEMO-001', 'DEMO-002'] as $sku) {
            $this->product($sku)->tags()->attach($bestseller->id);
        }

        $html = $this->get(route('admin.tags.index'))->assertOk()->getContent();

        preg_match('/<thead[^>]*>(.*?)<\/thead>/s', $html, $head);
        $expected = (new Tag)->isRelation('blogPosts') ? ['Tag', 'Slug', 'Products', 'Blog posts'] : ['Tag', 'Slug', 'Products'];
        $this->assertSame($expected, array_values(array_filter(
            array_map(fn ($cell) => trim(strip_tags($cell)), explode('</th>', $head[1])),
            fn ($text) => $text !== '' && $text !== 'Actions',
        )));

        // In name order.
        preg_match_all('/<tr data-tag="(\d+)"/', $html, $rows);
        $this->assertSame([(string) $bestseller->id, (string) $gift->id], $rows[1]);

        $this->assertStringContainsString('<a class="rowlink" href="' . route('admin.tags.edit', $bestseller) . '">Bestseller</a>', $html);
        $this->assertMatchesRegularExpression('/<tr data-tag="' . $bestseller->id . '".*?<span class="mono tag-slug">bestseller<\/span>.*?<span class="mono" data-products>2<\/span>/s', $html);
        $this->assertMatchesRegularExpression('/<tr data-tag="' . $gift->id . '".*?<span class="mono" data-products>0<\/span>/s', $html);

        $this->assertStringContainsString('aria-label="Actions for Bestseller"', $html);
        $this->assertMatchesRegularExpression('/<a href="' . preg_quote(route('admin.tags.edit', $bestseller), '/') . '" class="menu__item">.*?Edit<\/a>/s', $html);
        $this->assertMatchesRegularExpression(
            '/<form method="POST" action="' . preg_quote(route('admin.tags.destroy', $bestseller), '/') . '">.*?name="_method" value="DELETE".*?data-confirm="Delete Bestseller\?"/s',
            $html,
        );
    }

    public function test_search_narrows_the_list_and_offers_clear_search(): void
    {
        $this->tag('Bestseller');
        $this->tag('Gift idea');

        $html = $this->get(route('admin.tags.index', ['search' => ' Gift ']))->assertOk()->getContent();
        $this->assertStringContainsString('>Gift idea</a>', $html);
        $this->assertStringNotContainsString('>Bestseller</a>', $html);
        $this->assertStringContainsString('value="Gift"', $html);
        $this->assertStringContainsString('Clear search', $html);
        $this->assertStringNotContainsString('phead__line', $html);

        // A search sent as a list is ignored rather than failing the page.
        $this->get(route('admin.tags.index', ['search' => ['Gift']]))->assertOk()->assertSee('>Bestseller</a>', false);
    }

    public function test_the_empty_states(): void
    {
        $html = $this->get(route('admin.tags.index'))->assertOk()->getContent();
        $this->assertStringContainsString('No tags yet', $html);
        $this->assertStringNotContainsString('type="search"', $html);
        $this->assertStringNotContainsString('<div class="phead__acts">', $html);
        $this->assertMatchesRegularExpression('/<div class="empty">.*?<a href="' . preg_quote(route('admin.tags.create'), '/') . '" class="btn btn--primary">.*?New tag/s', $html);

        $this->tag('Bestseller');
        $html = $this->get(route('admin.tags.index', ['search' => 'Nothing']))->assertOk()->getContent();
        $this->assertStringContainsString('No tags match this search', $html);
        $this->assertStringContainsString('type="search"', $html);
        $this->assertStringContainsString('Clear search', $html);
    }

    public function test_the_pager_keeps_fifty_rows_and_bounds_the_rows_choice(): void
    {
        foreach (range(1, 51) as $n) {
            $this->tag(sprintf('Demo Tag %02d', $n));
        }

        $this->get(route('admin.tags.index'))->assertOk()
            ->assertSee('name="per"', false)
            ->assertSee('Demo Tag 50')
            ->assertDontSee('Demo Tag 51');
        $this->get(route('admin.tags.index', ['per' => 100]))->assertOk()->assertSee('Demo Tag 51');
        $this->get(route('admin.tags.index', ['per' => 20]))->assertOk()->assertDontSee('Demo Tag 21');
        $this->get(route('admin.tags.index', ['per' => 100000]))->assertOk()->assertDontSee('Demo Tag 51');
        $this->get(route('admin.tags.index', ['page' => 2]))->assertOk()->assertSee('Demo Tag 51');
    }

    public function test_the_new_tag_page_creates_or_goes_back(): void
    {
        $html = $this->get(route('admin.tags.create'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">New tag</h1>', $html);
        $this->assertStringContainsString('<form id="tag-form" method="POST"', $html);
        $this->assertStringContainsString('action="' . route('admin.tags.store') . '"', $html);
        $this->assertStringContainsString('data-save-mode="page"', $html);
        preg_match('/<form id="tag-form".*?<\/form>/s', $html, $form);
        $this->assertStringNotContainsString('name="_method"', $form[0]);
        $this->assertMatchesRegularExpression('/type="submit"[^>]*form="tag-form">\s*<svg[^>]*>.*?<\/svg>\s*Create tag/s', $html);
        // The way out is the header's back link to the list; there is no Cancel.
        $this->assertMatchesRegularExpression('/<a class="phead__back" href="' . preg_quote(route('admin.tags.index'), '/') . '"/', $html);
        $this->assertStringNotContainsString('data-cancel', $html);
        $this->assertStringNotContainsString('More actions for', $html);
        $this->assertMatchesRegularExpression('/<h2 class="sheet__title" id="tag-details-title">Details<\/h2>/', $html);
        $this->assertStringContainsString('name="name"', $html);

        $this->post(route('admin.tags.store'), ['name' => 'Gift idea'])->assertRedirect(route('admin.tags.index'));
        $this->assertSame('gift-idea', Tag::where('name', 'Gift idea')->value('slug'));
    }

    public function test_the_tag_page_saves_and_deletes_from_its_header(): void
    {
        $tag = $this->tag('Bestseller');
        $this->product('DEMO-001')->tags()->attach($tag->id);

        $html = $this->get(route('admin.tags.edit', $tag))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">Bestseller</h1>', $html);
        $this->assertStringContainsString('<span>ID <span class="mono">' . $tag->id . '</span></span>', $html);
        $line = (new Tag)->isRelation('blogPosts') ? '1 product, no blog posts.' : '1 product.';
        $this->assertStringContainsString('<p class="phead__line">' . $line . '</p>', $html);
        $this->assertStringContainsString('action="' . route('admin.tags.update', $tag) . '"', $html);
        $this->assertStringContainsString('name="_method" value="PUT"', $html);
        $this->assertMatchesRegularExpression('/name="name" value="Bestseller"/', $html);
        $this->assertStringContainsString('Slug: bestseller.', $html);
        $this->assertStringNotContainsString('data-discard', $html);
        $this->assertStringContainsString('aria-label="More actions for Bestseller"', $html);
        $this->assertMatchesRegularExpression(
            '/<form method="POST" action="' . preg_quote(route('admin.tags.destroy', $tag), '/') . '">.*?name="_method" value="DELETE".*?data-confirm="Delete Bestseller\?"/s',
            $html,
        );

        $this->put(route('admin.tags.update', $tag), ['name' => 'Best seller'])->assertRedirect(route('admin.tags.index'));
        $this->assertSame('best-seller', $tag->fresh()->slug);

        $this->delete(route('admin.tags.destroy', $tag))->assertRedirect(route('admin.tags.index'));
        $this->assertSame(0, Tag::count());
        $this->assertSame(0, \DB::table('product_tag')->count(), 'The tag leaves its products.');
    }

    public function test_a_refused_save_keeps_what_was_sent(): void
    {
        $this->tag('Bestseller');
        $other = $this->tag('Gift idea');

        $this->from(route('admin.tags.edit', $other))
            ->put(route('admin.tags.update', $other), ['name' => 'Bestseller'])
            ->assertRedirect(route('admin.tags.edit', $other))
            ->assertSessionHasErrors('name');

        $html = $this->get(route('admin.tags.edit', $other))->assertOk()->getContent();

        $this->assertStringContainsString('data-save-failed', $html);
        $this->assertStringContainsString('data-start-dirty', $html);
        $this->assertMatchesRegularExpression('/name="name" value="Bestseller"/', $html);
        $this->assertSame('Gift idea', $other->fresh()->name, 'Nothing was saved.');
    }
}
