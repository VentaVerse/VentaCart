<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use App\Services\ExtensionManager;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\StoreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Vite;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\HtmlString;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The shared admin UI kit: its parts render in this app, its specimen page
 * is open to signed-in admins only, and none of its files name an app (the
 * kit is carried byte for byte by more than one, and only accent.css is
 * each app's own).
 */
class UiKitTest extends TestCase
{
    use RefreshDatabase;

    private const KIT_FILES = [
        'resources/css/ui',
        'resources/js/ui',
        'resources/views/components/ui',
        'resources/views/layouts/admin',
        'resources/views/layouts/admin.blade.php',
        'resources/views/ui',
    ];

    /** The kit's own Vite entries: the only ones its pages may load. */
    private const KIT_ENTRIES = ['resources/css/ui/admin.css', 'resources/js/ui/admin.js'];

    public function test_a_guest_is_sent_to_sign_in(): void
    {
        $this->get('/admin/ui')->assertRedirect(route('login'));
    }

    public function test_a_signed_in_shopper_is_sent_to_sign_in(): void
    {
        $customer = Customer::create([
            'store_id' => 1,
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'email' => 'juan@example.com',
            'password' => bcrypt('secret-password'),
        ]);

        $this->actingAs($customer, 'customer');
        // actingAs() also makes the shopper guard the default; a real
        // request reaches the admin's own guard, which has no one signed in.
        $this->app['auth']->shouldUse('web');

        $this->get('/admin/ui')->assertRedirect(route('login'));
    }

    public function test_any_signed_in_admin_may_open_it(): void
    {
        // An admin with no role holds no permission at all.
        $this->actingAs(User::factory()->withoutRole()->create());

        $this->get(route('ui.specimen'))->assertOk();
    }

    public function test_the_specimen_page_renders_every_part_for_a_signed_in_admin(): void
    {
        $entries = $this->recordViteEntries();
        $user = User::factory()->role(Role::SUPER_ADMIN)->create(['name' => 'Maria <b>Santos</b>']);

        $response = $this->actingAs($user)->get(route('ui.specimen'));

        $response->assertOk();
        $html = $response->getContent();
        $this->assertStringContainsString('<h1 class="phead__title">UI kit</h1>', $html);
        $this->assertStringContainsString('class="skip" href="#content"', $html);
        $this->assertStringContainsString('data-theme-set="dark"', $html);
        $this->assertStringContainsString('<section class="specimens__pane" data-theme="dark"', $html);
        $this->assertStringContainsString('data-chart', $html);
        $this->assertStringContainsString('data-sortable-list', $html);
        $this->assertStringContainsString('Page 1 of 10', $html);
        $this->assertStringContainsString('<span class="nav__name">VentaCart</span>', $html);
        $this->assertStringContainsString('<form method="POST" action="' . route('logout') . '">', $html);
        $this->assertStringContainsString('href="' . route('admin.profile.edit') . '"', $html);
        $this->assertStringContainsString('Maria &lt;b&gt;Santos&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<x-', $html);
        $this->assertStringNotContainsString("\u{2014}", $html);

        // Only the kit's own stylesheet and script: the older admin bundles
        // handle the same data attributes and would act twice.
        $this->assertSame([], array_values(array_diff($entries->all, self::KIT_ENTRIES)));
    }

    public function test_the_brand_draws_the_logo_when_given_and_the_letter_mark_otherwise(): void
    {
        $withLogo = Blade::render('<x-layouts::admin.nav :items="[]" home="/home" :brand="$brand" :logo="$logo" />', ['brand' => 'Shop "One"', 'logo' => '/images/logo.png?v=1&x=2']);

        $this->assertStringContainsString('<img class="nav__logo" src="/images/logo.png?v=1&amp;x=2" alt="Shop &quot;One&quot;">', $withLogo);
        $this->assertStringNotContainsString('nav__plate', $withLogo);
        $this->assertStringNotContainsString('nav__name', $withLogo);
        $this->assertStringNotContainsString('nav__mark', $withLogo);

        foreach (['', null] as $logo) {
            $plain = Blade::render('<x-layouts::admin.nav :items="[]" home="/home" brand="shop" :logo="$logo" />', ['logo' => $logo]);
            $this->assertStringContainsString('<span class="nav__mark" aria-hidden="true">S</span>', $plain);
            $this->assertStringContainsString('<span class="nav__name">shop</span>', $plain);
            $this->assertStringNotContainsString('<img', $plain);
        }
    }

    public function test_the_header_search_dispatches_ui_search_and_stays_on_a_phone(): void
    {
        $user = User::factory()->create();
        $html = $this->actingAs($user)->get(route('ui.specimen'))->assertOk()->getContent();

        $this->assertStringContainsString('<button type="button" class="header__search" aria-label="Search everything" data-search>', $html);
        $this->assertStringContainsString('<kbd class="header__search-hint">Ctrl K</kbd>', $html);
        $this->assertStringContainsString("doc.dispatchEvent(new CustomEvent('ui:search'))", File::get(base_path('resources/js/ui/admin.js')));

        $shell = File::get(base_path('resources/css/ui/shell.css'));
        $this->assertMatchesRegularExpression('/@media \(max-width: 639px\) \{\s*\.header__search \{[^}]*width: var\(--hit-touch\)/', $shell, 'on a phone it is an icon button, never hidden');
        $this->assertStringNotContainsString('.header__search { display: none', $shell);

        $plain = Blade::render('<x-layouts::admin title="T" :nav="[]" :search="null" :user="$user">Body</x-layouts::admin>', ['user' => $user]);
        $this->assertStringNotContainsString('header__search', $plain, 'no search prop, no button');
    }

    public function test_the_nav_foot_is_drawn_only_when_given(): void
    {
        $html = Blade::render('<x-layouts::admin.nav :items="[]" home="/" brand="Shop" :foot="$foot" />', ['foot' => new HtmlString('<p>Version 1.0.0 <a href="/notes">Notes &amp; more</a></p>')]);
        $this->assertStringContainsString('<div class="nav__foot"><p>Version 1.0.0 <a href="/notes">Notes &amp; more</a></p></div>', $html);

        foreach ([null, ''] as $foot) {
            $this->assertStringNotContainsString('nav__foot', Blade::render('<x-layouts::admin.nav :items="[]" home="/" brand="Shop" :foot="$foot" />', ['foot' => $foot]));
        }

        $page = $this->actingAs(User::factory()->create())->get(route('ui.specimen'))->getContent();
        $this->assertStringContainsString('<div class="nav__foot">', $page);
    }

    public function test_a_page_can_name_the_document_without_a_page_header(): void
    {
        view()->share('errors', new ViewErrorBag);
        $user = User::factory()->create();

        $bare = Blade::render('<x-layouts::admin title="Orders" :header="false" :user="$user">Body</x-layouts::admin>', ['user' => $user]);
        $this->assertStringContainsString('<title>Orders</title>', $bare);
        $this->assertStringNotContainsString('class="phead', $bare);
        $this->assertStringContainsString('Body', $bare);

        $drawn = Blade::render('<x-layouts::admin title="Orders" :user="$user">Body</x-layouts::admin>', ['user' => $user]);
        $this->assertStringContainsString('<h1 class="phead__title">Orders</h1>', $drawn);
    }

    public function test_the_confirm_leaves_an_element_inside_data_confirm_own_alone(): void
    {
        $js = File::get(base_path('resources/js/ui/admin.js'));

        $this->assertStringContainsString("asker.closest('[data-confirm-own]')) return;", $js);
    }

    public function test_the_change_password_form_names_the_account_for_a_password_manager(): void
    {
        view()->share('errors', new ViewErrorBag);
        $user = User::factory()->create(['email' => 'kit@example.com']);

        $html = Blade::render('<x-layouts::admin.account :user="$user" password-url="/password" />', ['user' => $user]);

        $this->assertMatchesRegularExpression('/<input type="text" value="[^"]+" autocomplete="username" aria-hidden="true" tabindex="-1" hidden>/', $html);
        $this->assertStringNotContainsString('name="username"', $html, 'the field is never sent');
    }

    public function test_the_sign_in_brand_row_sits_above_the_card(): void
    {
        $pages = File::get(base_path('resources/css/ui/pages.css'));

        foreach (['.auth__brand {', '.auth__logo {', '.auth__name {'] as $rule) {
            $this->assertStringContainsString($rule, $pages);
        }
        $this->assertMatchesRegularExpression('/\.auth__main \{[^}]*flex-direction: column/', $pages);

        $page = $this->actingAs(User::factory()->create())->get(route('ui.specimen'))->getContent();
        $this->assertStringContainsString('<div class="auth__brand">', $page);
    }

    public function test_a_hidden_help_tip_takes_no_room_so_a_help_at_the_edge_never_widens_the_page(): void
    {
        $css = (string) file_get_contents(resource_path('css/ui/components.css'));

        $this->assertMatchesRegularExpression('~\.help::after \{\s*content: none;~', $css);
        $this->assertStringContainsString('.help:hover::after, .help:focus-visible::after { content: attr(data-tip);', $css);
        $this->assertStringContainsString('.help.is-quiet::after { content: none; }', $css);
    }

    public function test_a_nav_group_folds_with_a_slide_and_a_closed_one_is_inert(): void
    {
        view()->share('errors', new ViewErrorBag);
        $entry = fn (string $key, array $more = []) => ['key' => $key, 'label' => ucfirst($key), 'url' => '/'.$key, 'icon' => null, 'route' => null, 'children' => [], ...$more];
        $items = [
            $entry('sales', ['url' => null, 'children' => [$entry('orders')]]),
            $entry('catalog', ['url' => null, 'children' => [$entry('products')]]),
        ];

        $html = Blade::render('<x-layouts::admin.nav-items :items="$items" active="orders" :trail="$trail" />', ['items' => $items, 'trail' => ['sales']]);

        $this->assertMatchesRegularExpression('~aria-controls="nav-sales" data-nav-toggle>.*?</button>\s*<div class="nav__fold" id="nav-sales"><ul class="nav__sub">~s', $html);
        $this->assertMatchesRegularExpression('~aria-controls="nav-catalog" data-nav-toggle>.*?</button>\s*<div class="nav__fold" id="nav-catalog" inert><ul class="nav__sub">~s', $html);
        $this->assertStringNotContainsString(' hidden', $html);

        $shell = (string) file_get_contents(resource_path('css/ui/shell.css'));
        $this->assertStringContainsString('.nav__link[aria-expanded="true"] + .nav__fold { grid-template-rows: 1fr; }', $shell);
        $this->assertStringContainsString('.nav.is-ready .nav__fold { transition: grid-template-rows var(--motion-base) var(--ease); }', $shell);

        $js = (string) file_get_contents(resource_path('js/ui/admin.js'));
        $this->assertStringContainsString("n.classList.add('is-ready')", $js);
        $this->assertStringContainsString('sub.inert = true', $js);
    }

    public function test_the_nav_is_the_admin_menu_in_its_order(): void
    {
        $manager = app(ExtensionManager::class);
        foreach ($manager->discovered()->keys() as $name) {
            if ($manager->state($name) === 'not_installed') {
                $manager->install($name);
            }
        }
        $manager->bootEnabled();

        $this->actingAs(User::factory()->role(Role::SUPER_ADMIN)->create());
        $html = $this->get(route('ui.specimen'))->assertOk()->getContent();

        preg_match_all('~<li class="nav__item">\s*<(?:a|button)[^>]*>.*?<span class="nav__label">([^<]+)</span>~s', $this->topLevelNav($html), $m);

        $this->assertSame(
            ['Dashboard', 'Sales', 'Fulfillment', 'Catalog', 'Customers', 'Content', 'Themes', 'Marketing', 'Extensions', 'Settings'],
            $m[1],
        );
        $this->assertStringContainsString('href="' . route('admin.orders.index') . '"', $html);
        $this->assertStringContainsString('href="' . route('admin.products.index') . '"', $html);
    }

    public function test_the_nav_shows_only_what_the_admin_may_open(): void
    {
        $this->seed([StoreSeeder::class, RolePermissionSeeder::class]);
        $this->actingAs(User::factory()->role('staff')->create());

        $html = $this->get(route('ui.specimen'))->assertOk()->getContent();

        $this->assertStringContainsString('href="' . route('admin.orders.index') . '"', $html);
        $this->assertStringNotContainsString('href="' . route('admin.settings.index') . '"', $html);
        $this->assertStringNotContainsString('href="' . route('admin.extensions.index') . '"', $html);
    }

    /** @return array<string, array{0: string}> */
    public static function parts(): array
    {
        return [
            'badge' => ['<x-ui.badge>Draft</x-ui.badge>'],
            'banner' => ['<x-ui.banner>Saved.</x-ui.banner>'],
            'bulk-bar' => ['<x-ui.bulk-bar />'],
            'button' => ['<x-ui.button>Save</x-ui.button>'],
            'chart' => ['<x-ui.chart caption="Sales" :labels="[\'Mon\']" :series="[[\'label\' => \'Sales\', \'values\' => [3]]]" />'],
            'chart, empty' => ['<x-ui.chart caption="Sales" />'],
            'checkbox' => ['<x-ui.checkbox label="Pick" />'],
            'confirm' => ['<x-ui.confirm />'],
            'drawer' => ['<x-ui.drawer id="d" title="Order">Body</x-ui.drawer>'],
            'empty' => ['<x-ui.empty title="Nothing yet" />'],
            'field' => ['<x-ui.field for="f">Control</x-ui.field>'],
            'flash' => ['<x-ui.flash />'],
            'form' => ['<x-ui.form id="f">Fields</x-ui.form>'],
            'icon' => ['<x-ui.icon name="check" />'],
            'image-field' => ['<x-ui.image-field name="image" label="Image" />'],
            'image-shown' => ['<x-ui.image-shown />'],
            'input' => ['<x-ui.input name="name" />'],
            'menu-item' => ['<x-ui.menu-item>Edit</x-ui.menu-item>'],
            'modal' => ['<x-ui.modal id="m" title="Title">Body</x-ui.modal>'],
            'page-size-kept' => ['<x-ui.page-size-kept :default="20" />'],
            'row-menu' => ['<x-ui.row-menu label="Actions" />'],
            'save-actions' => ['<x-ui.save-actions form="f" />'],
            'select' => ['<x-ui.select name="s" />'],
            'settings-sheet' => ['<x-ui.settings-sheet title="Mail server">Rows</x-ui.settings-sheet>'],
            'settings-shell' => ['<x-ui.settings-shell>Pane</x-ui.settings-shell>'],
            'sortable' => ['<x-ui.sortable label="Items"><x-ui.sortable-item id="1" name="One">One</x-ui.sortable-item></x-ui.sortable>'],
            'stat-tile' => ['<x-ui.stat-tile label="Sales" />'],
            'switch' => ['<x-ui.switch name="on" label="On" />'],
            'table' => ['<x-ui.table caption="Rows"><x-slot:head><tr><th>A</th></tr></x-slot:head></x-ui.table>'],
            'toast' => ['<x-ui.toast>Done.</x-ui.toast>'],
        ];
    }

    #[DataProvider('parts')]
    public function test_every_kit_part_renders_with_minimal_props(string $tag): void
    {
        view()->share('errors', new ViewErrorBag);

        $html = Blade::render($tag);

        if (! str_contains($tag, 'page-size-kept')) {
            $this->assertNotSame('', trim($html));
        }
        $this->assertStringNotContainsString('<x-', $html);
    }

    public function test_the_pager_renders_from_a_paginator(): void
    {
        view()->share('errors', new ViewErrorBag);
        $html = Blade::render('<x-ui.pager :paginator="$p" />', ['p' => new LengthAwarePaginator([1, 2], 45, 20, 1, ['path' => '/items'])]);

        $this->assertStringContainsString('Page 1 of 3', $html);
        $this->assertStringContainsString('name="per_page"', $html);
    }

    public function test_a_grouped_table_holds_one_tbody_per_group_and_the_group_checkbox_in_its_head_row(): void
    {
        view()->share('errors', new ViewErrorBag);
        $html = Blade::render(<<<'BLADE'
            <x-ui.table grouped phone="cards" caption="Orders">
                <x-slot:bulk><x-ui.bulk-bar>Print</x-ui.bulk-bar></x-slot:bulk>
                <x-slot:head><tr><th><span class="th-check"><label class="checkcell"><x-ui.checkbox bare label="Select every order" data-all-check /></label><span>Products</span></span></th><th>Total</th></tr></x-slot:head>
                @foreach ([1, 2] as $g)
                    <tbody class="tgroup"><tr class="tgroup__head"><td colspan="2"><div class="tgroup__bar"><div class="tgroup__lead"><label class="checkcell"><x-ui.checkbox bare label="Select" name="ids[]" :value="$g" data-row-check /></label><span class="tgroup__title">G{{ $g }}</span></div></div></td></tr>
                    <tr><td>Line</td><td class="tgroup__span" rowspan="1" data-label="Total">9</td></tr></tbody>
                @endforeach
            </x-ui.table>
            BLADE);

        $this->assertStringContainsString('class="table table--phone-cards table--grouped"', $html);
        $this->assertStringContainsString('data-bulk-scope', $html);
        $this->assertSame(2, substr_count($html, '<tbody class="tgroup">'));
        $this->assertSame(2, substr_count($html, '<tbody'));
        $this->assertSame(1, substr_count($html, 'aria-label="Select every order"'));
        $this->assertSame(2, substr_count($html, 'name="ids[]"'));
        $this->assertMatchesRegularExpression('/<tr class="tgroup__head">.*?data-row-check.*?G1/s', $html);
    }

    public function test_a_grouped_table_works_without_any_checkbox(): void
    {
        view()->share('errors', new ViewErrorBag);
        $html = Blade::render(<<<'BLADE'
            <x-ui.table grouped phone="cards" caption="Orders">
                <x-slot:head><tr><th>Products</th><th>Total</th></tr></x-slot:head>
                <tbody class="tgroup"><tr class="tgroup__head"><td colspan="2"><div class="tgroup__bar"><div class="tgroup__lead"><span class="tgroup__title">G1</span></div></div></td></tr>
                <tr><td>Line</td><td class="tgroup__span" rowspan="1" data-label="Total">9</td></tr></tbody>
            </x-ui.table>
            BLADE);

        $this->assertStringContainsString('class="table table--phone-cards table--grouped"', $html);
        $this->assertStringNotContainsString('data-bulk-scope', $html);
        $this->assertStringNotContainsString('checkbox', $html);
        $this->assertSame(1, substr_count($html, '<tbody'));
        $this->assertStringContainsString('<tr class="tgroup__head">', $html);
    }

    public function test_a_table_that_is_not_grouped_keeps_its_one_tbody_and_row_hover(): void
    {
        view()->share('errors', new ViewErrorBag);
        $html = Blade::render('<x-ui.table caption="Rows"><x-slot:head><tr><th>A</th></tr></x-slot:head><tr><td>1</td></tr></x-ui.table>');

        $this->assertStringContainsString('<table class="table table--rows table--phone-columns">', $html);
        $this->assertStringContainsString('<tbody><tr><td>1</td></tr></tbody>', $html);
    }

    public function test_the_settings_shell_draws_the_groups_and_the_current_row_and_no_row_out(): void
    {
        view()->share('errors', new ViewErrorBag);
        $groups = [
            ['label' => 'Store', 'items' => [
                ['key' => 'general', 'label' => 'General', 'line' => 'Store details.', 'icon' => 'home', 'keywords' => ['name', 'address'], 'url' => '/settings/general', 'current' => true],
                ['key' => 'mail', 'label' => 'Email', 'line' => 'The mail server.', 'icon' => 'inbox', 'keywords' => 'smtp', 'url' => '/settings/mail'],
            ]],
            ['label' => 'Set elsewhere', 'items' => [
                ['key' => 'payments', 'label' => 'Payments', 'line' => 'Methods.', 'icon' => 'wallet', 'keywords' => [], 'url' => '/extensions/payments', 'elsewhere' => 'In Extensions'],
            ]],
        ];

        $html = Blade::render('<x-ui.settings-shell :groups="$groups" list-url="/settings" heading="General" line="Store details.">Pane</x-ui.settings-shell>', ['groups' => $groups]);

        $this->assertStringContainsString('set-shell--pane', $html);
        $this->assertStringContainsString('<a class="set-shell__back" href="/settings">', $html);
        $this->assertStringContainsString('<h1 class="phead__title">General</h1>', $html);
        $this->assertMatchesRegularExpression('~href="/settings/general"\s+class="set-row is-active"\s+aria-current="page"~', $html);
        $this->assertStringContainsString('data-keywords="name address"', $html);
        $this->assertStringContainsString('data-keywords="smtp"', $html);
        $this->assertMatchesRegularExpression('~href="/extensions/payments"\s+class="set-row"~', $html);
        $this->assertStringNotContainsString('set-row--out', $html);
        $this->assertStringNotContainsString('In Extensions', $html);
        $this->assertStringContainsString('data-group="Set elsewhere"', $html);
        $this->assertStringContainsString('role="listbox"', $html);

        $landing = Blade::render('<x-ui.settings-shell :groups="$groups" list-url="/settings" landing>Pane</x-ui.settings-shell>', ['groups' => $groups]);
        $this->assertStringContainsString('set-shell--landing', $landing);
    }

    public function test_every_kit_part_has_a_test(): void
    {
        $tested = array_merge(array_keys(self::parts()), ['pager', 'sortable-item']);
        foreach (File::files(resource_path('views/components/ui')) as $file) {
            $this->assertContains($file->getBasename('.blade.php'), $tested, $file->getFilename() . ' has no render test');
        }
    }

    public function test_no_view_or_kit_file_draws_a_save_bar(): void
    {
        $this->assertFileDoesNotExist(resource_path('views/components/ui/savebar.blade.php'));

        $roots = array_merge(self::KIT_FILES, ['resources/views', 'resources/css', 'resources/js'], array_map(
            fn (string $dir) => str_replace(base_path().'/', '', $dir),
            File::glob(base_path('extensions/*/resources')) ?: [],
        ));
        $found = [];
        $read = 0;
        foreach (array_unique($roots) as $path) {
            $this->assertFileExists(base_path($path));
            $files = is_dir(base_path($path)) ? File::allFiles(base_path($path)) : [new \SplFileInfo(base_path($path))];
            foreach ($files as $file) {
                $source = (string) file_get_contents($file->getPathname());
                $read++;
                foreach (['/savebar/', '/Unsaved changes/'] as $pattern) {
                    if (preg_match($pattern, $source) === 1) {
                        $found[] = str_replace(base_path().'/', '', $file->getPathname()).' matches '.$pattern;
                    }
                }
            }
        }

        $this->assertGreaterThan(100, $read);
        $this->assertSame([], $found);
    }

    public function test_no_kit_file_names_an_app_or_its_parts(): void
    {
        $found = [];
        foreach (self::KIT_FILES as $path) {
            $files = is_dir(base_path($path)) ? File::allFiles(base_path($path)) : [new \SplFileInfo(base_path($path))];
            $this->assertNotEmpty($files, $path);
            foreach ($files as $file) {
                $name = $file->getPathname();
                // The accent is the one kit file each app writes for itself.
                if (preg_match('~/accent(-[a-z]+)?\.css$~', $name) === 1) {
                    continue;
                }
                $source = file_get_contents($name);
                foreach (['/ventasync/i', '/ventacart/i', '/inventory/i', '/(?<![>\w])route\(/', '/config\(\'(?!app\.name)/', '/App\\\\(?!Support\\\\Media)/', '/\x{2014}/u'] as $pattern) {
                    if (preg_match($pattern, $source) === 1) {
                        $found[] = str_replace(base_path() . '/', '', $name) . ' matches ' . $pattern;
                    }
                }
            }
        }

        $this->assertSame([], $found);
    }

    /** The nav's top level only: its own list, before any open group's list. */
    private function topLevelNav(string $html): string
    {
        preg_match('~<ul class="nav__list">(.*)</ul>\s*</nav>~s', $html, $m);
        $list = $m[1] ?? '';

        // Drop every nested list, innermost first, so only top-level items remain.
        do {
            $list = preg_replace('~<ul class="nav__sub"[^>]*>(?:(?!<ul ).)*?</ul>~s', '', $list, -1, $count);
        } while ($count > 0);

        return $list;
    }

    /**
     * Records the entries every @vite call asks for, and prints nothing, so
     * the test sees what a page loads whether or not a build exists.
     */
    private function recordViteEntries(): object
    {
        $record = new class
        {
            /** @var list<string> */
            public array $all = [];
        };

        $this->swap(Vite::class, new class($record) extends Vite
        {
            public function __construct(private object $record) {}

            public function __invoke($entrypoints, $buildDirectory = null)
            {
                array_push($this->record->all, ...(array) $entrypoints);

                return new HtmlString('');
            }
        });

        return $record;
    }
}
