<?php

namespace Tests\Feature\Content;

use App\Models\Page;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The store pages list and the page record, drawn with the admin UI kit: the header with New
 * page, the search and status filter, the table with each page's address, order, status and
 * menu, the pager and the empty states; then the editor record with the title and body in the
 * main column and Status, Address and SEO in the side column, Save in the header and the save
 * bar, and View in store and Delete in the header's overflow menu. The writes are as before.
 */
class PageAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
        $this->actingAs(User::factory()->create());
    }

    private function page(string $title, bool $active = true, int $order = 0): Page
    {
        return Page::create(['store_id' => 1, 'title' => $title, 'slug' => Str::slug($title), 'body' => '<p>Body</p>', 'is_active' => $active, 'sort_order' => $order]);
    }

    public function test_the_list_offers_new_page_and_shows_each_page_with_its_menu(): void
    {
        $about = $this->page('About us', true, 1);
        $terms = $this->page('Terms', false, 2);

        $html = $this->get(route('admin.pages.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">Pages</h1>', $html);
        $this->assertStringContainsString('<p class="phead__line">2 pages.</p>', $html);
        $this->assertMatchesRegularExpression(
            '/<div class="phead__acts">\s*<a href="' . preg_quote(route('admin.pages.create'), '/') . '" class="btn btn--primary">.*?New page\s*<\/a>/s',
            $html,
        );
        $this->assertStringContainsString('<input class="input" type="search" name="search" value="" placeholder="Page title"', $html);
        $this->assertStringContainsString('<select class="select" name="status" data-list-filter="status">', $html);
        $this->assertStringContainsString('table--phone-cards', $html);
        $this->assertStringNotContainsString('v-head', $html);
        $this->assertStringNotContainsString('v-table', $html);

        // In sort order.
        preg_match_all('/<tr data-page="(\d+)"/', $html, $rows);
        $this->assertSame([(string) $about->id, (string) $terms->id], $rows[1]);

        $this->assertStringContainsString('<a class="rowlink" href="' . route('admin.pages.edit', $about) . '">About us</a>', $html);
        $this->assertStringContainsString('href="' . url('/about-us') . '" target="_blank" rel="noopener">/about-us</a>', $html);
        $this->assertMatchesRegularExpression('/<tr data-page="' . $about->id . '"[^>]*>.*?badge--good">Active</s', $html);
        $this->assertMatchesRegularExpression('/<tr data-page="' . $terms->id . '" class="is-off">.*?badge--neutral">Inactive</s', $html);
        $this->assertStringContainsString('aria-label="Actions for About us"', $html);
        $this->assertMatchesRegularExpression(
            '/<form method="POST" action="' . preg_quote(route('admin.pages.destroy', $about), '/') . '">.*?name="_method" value="DELETE".*?data-confirm="Delete About us\?"/s',
            $html,
        );
    }

    public function test_search_and_status_narrow_the_list(): void
    {
        $this->page('About us');
        $this->page('Terms', false);

        $html = $this->get(route('admin.pages.index', ['search' => ' Terms ']))->assertOk()->getContent();
        $this->assertStringContainsString('>Terms</a>', $html);
        $this->assertStringNotContainsString('>About us</a>', $html);
        $this->assertStringContainsString('value="Terms"', $html);
        $this->assertStringContainsString('Clear filters', $html);
        $this->assertStringNotContainsString('phead__line', $html);

        $html = $this->get(route('admin.pages.index', ['status' => 'active']))->assertOk()->getContent();
        $this->assertStringContainsString('>About us</a>', $html);
        $this->assertStringNotContainsString('>Terms</a>', $html);
        $this->assertStringContainsString('<option value="active" selected>', $html);

        // A filter sent as a list, or a status it does not know, is ignored.
        $this->get(route('admin.pages.index', ['search' => ['Terms'], 'status' => 'gone']))->assertOk()
            ->assertSee('>About us</a>', false)->assertSee('>Terms</a>', false);
    }

    public function test_the_empty_states(): void
    {
        $html = $this->get(route('admin.pages.index'))->assertOk()->getContent();
        $this->assertStringContainsString('No pages yet', $html);
        $this->assertStringNotContainsString('type="search"', $html);
        $this->assertStringNotContainsString('<div class="phead__acts">', $html);
        $this->assertMatchesRegularExpression('/<div class="empty">.*?<a href="' . preg_quote(route('admin.pages.create'), '/') . '" class="btn btn--primary">.*?New page/s', $html);

        $this->page('About us');
        $html = $this->get(route('admin.pages.index', ['search' => 'Nothing']))->assertOk()->getContent();
        $this->assertStringContainsString('No pages match', $html);
        $this->assertStringContainsString('type="search"', $html);
    }

    public function test_the_pager_keeps_twenty_rows_and_bounds_the_rows_choice(): void
    {
        foreach (range(1, 21) as $n) {
            $this->page(sprintf('Demo Page %02d', $n), true, $n);
        }

        $this->get(route('admin.pages.index'))->assertOk()
            ->assertSee('name="per"', false)
            ->assertSee('Demo Page 20')
            ->assertDontSee('Demo Page 21');
        $this->get(route('admin.pages.index', ['per' => 50]))->assertOk()->assertSee('Demo Page 21');
        $this->get(route('admin.pages.index', ['per' => 100000]))->assertOk()->assertDontSee('Demo Page 21');
        $this->get(route('admin.pages.index', ['page' => 2]))->assertOk()->assertSee('Demo Page 21');
    }

    public function test_the_new_page_record_is_an_editor_with_a_side_column(): void
    {
        $html = $this->get(route('admin.pages.create'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">New page</h1>', $html);
        $this->assertStringContainsString('<form id="page-form" method="POST"', $html);
        $this->assertStringContainsString('action="' . route('admin.pages.store') . '"', $html);
        $this->assertStringContainsString('data-save-mode="page"', $html);
        $this->assertMatchesRegularExpression('/type="submit"[^>]*form="page-form">\s*<svg[^>]*>.*?<\/svg>\s*Create page/s', $html);
        // The way out is the header's back link to the list; there is no Cancel.
        $this->assertMatchesRegularExpression('/<a class="phead__back" href="' . preg_quote(route('admin.pages.index'), '/') . '"/', $html);
        $this->assertStringNotContainsString('data-cancel', $html);
        $this->assertStringNotContainsString('More actions for', $html);

        // The title and the body in the main column; Status, Address and SEO beside it.
        $this->assertStringContainsString('<div class="pform pform--record pform--main-first">', $html);
        preg_match('/<div class="pform__main">(.*?)<aside class="pform__side"/s', $html, $main);
        $this->assertStringContainsString('name="title"', $main[1]);
        $this->assertStringContainsString('name="body" rows="18" data-editor="page"', $main[1]);
        preg_match('/<aside class="pform__side"[^>]*>(.*?)<\/aside>/s', $html, $side);
        preg_match_all('/<h2 class="sheet__title"[^>]*>([^<]+)<\/h2>/', $side[1], $cards);
        $this->assertSame(['Status', 'Address', 'SEO'], $cards[1]);
        foreach (['is_active', 'sort_order', 'slug', 'meta_title', 'meta_description'] as $field) {
            $this->assertStringContainsString('name="' . $field . '"', $side[1], $field);
        }
        $this->assertStringContainsString('vendor/tinymce/tinymce.min.js', $html);

        $this->post(route('admin.pages.store'), ['title' => 'Delivery', 'body' => '<p>Two days.</p>', 'is_active' => '0', 'sort_order' => 3])
            ->assertRedirect(route('admin.pages.index'));
        $page = Page::where('title', 'Delivery')->firstOrFail();
        $this->assertSame('delivery', $page->slug);
        $this->assertFalse($page->is_active);
        $this->assertSame(3, (int) $page->sort_order);
    }

    public function test_the_page_record_saves_and_deletes_from_its_header(): void
    {
        $page = $this->page('About us');

        $html = $this->get(route('admin.pages.edit', $page))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">About us</h1>', $html);
        $this->assertStringContainsString('<span>ID <span class="mono">' . $page->id . '</span></span>', $html);
        $this->assertStringContainsString('Updated <span class="mono">' . $page->updated_at->format('Y-m-d') . '</span>', $html);
        $this->assertStringContainsString('action="' . route('admin.pages.update', $page) . '"', $html);
        $this->assertStringContainsString('name="_method" value="PUT"', $html);
        $this->assertStringNotContainsString('data-discard', $html);
        $this->assertStringContainsString('href="' . url('/about-us') . '" target="_blank" rel="noopener">' . url('/about-us') . '</a>', $html);
        $this->assertStringContainsString('aria-label="More actions for About us"', $html);
        $this->assertMatchesRegularExpression('/<a href="' . preg_quote(url('/about-us'), '/') . '" class="menu__item" target="_blank" rel="noopener">.*?View in store<\/a>/s', $html);
        $this->assertMatchesRegularExpression(
            '/<form method="POST" action="' . preg_quote(route('admin.pages.destroy', $page), '/') . '">.*?name="_method" value="DELETE".*?data-confirm="Delete About us\?"/s',
            $html,
        );

        $this->put(route('admin.pages.update', $page), ['title' => 'About the store', 'slug' => '', 'body' => '<p>New</p>', 'is_active' => '1', 'meta_title' => 'About'])
            ->assertRedirect(route('admin.pages.edit', $page));
        $page->refresh();
        $this->assertSame('about-the-store', $page->slug);
        $this->assertSame('About', $page->meta_title);

        $this->delete(route('admin.pages.destroy', $page))->assertRedirect(route('admin.pages.index'));
        $this->assertSame(0, Page::count());
    }

    public function test_a_refused_save_keeps_what_was_sent(): void
    {
        $this->page('About us');
        $other = $this->page('Terms');

        $this->from(route('admin.pages.edit', $other))
            ->put(route('admin.pages.update', $other), ['title' => 'Terms of sale', 'slug' => 'about-us'])
            ->assertRedirect(route('admin.pages.edit', $other))
            ->assertSessionHasErrors('slug');

        $html = $this->get(route('admin.pages.edit', $other))->assertOk()->getContent();

        $this->assertStringContainsString('data-save-failed', $html);
        $this->assertStringContainsString('data-start-dirty', $html);
        $this->assertMatchesRegularExpression('/name="title" value="Terms of sale"/', $html);
        $this->assertSame('Terms', $other->fresh()->title, 'Nothing was saved.');
    }
}
