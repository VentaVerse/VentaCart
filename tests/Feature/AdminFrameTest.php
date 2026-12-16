<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\Product;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\ExtensionManager;
use App\Services\ThemeService;
use App\Support\StoreIdentity;
use Extensions\CourierFulfillment\PlacementMap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Vite;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Every admin page sits in the UI kit's frame: the menu with its counts and
 * the current entry lit, the store's brand, the account menu's Change
 * password dialog, and the sign-in pages on the kit's auth pattern.
 */
class AdminFrameTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->role(Role::SUPER_ADMIN)->create([
            'name' => 'Maria Santos',
            'password' => Hash::make('current-password'),
        ]);
    }

    private function enable(string ...$names): void
    {
        $manager = app(ExtensionManager::class);
        foreach ($names as $name) {
            if ($manager->state($name) === 'not_installed') {
                $manager->install($name);
            }
        }
        $manager->bootEnabled();
    }

    /** The nav entry (an <a> or a group's <button>) whose label is $label. */
    private function navEntry(string $html, string $label): string
    {
        $this->assertMatchesRegularExpression(
            '~<(a|button)\b[^>]*class="nav__link[^"]*"[^>]*>(?:(?!</\1>).)*?<span class="nav__label">' . preg_quote($label, '~') . '</span>~s',
            $html,
            "No nav entry named {$label}",
        );
        preg_match('~<(a|button)\b[^>]*class="nav__link[^"]*"[^>]*>(?:(?!</\1>).)*?<span class="nav__label">' . preg_quote($label, '~') . '</span>.*?</\1>~s', $html, $m);

        return $m[0];
    }

    /** The sidebar alone: the page's own content may light its own menus. */
    private function sidebar(string $html): string
    {
        $this->assertSame(1, preg_match('~<aside class="nav" id="admin-nav".*?</aside>~s', $html, $m));

        return $m[0];
    }

    /** The Vite entries the page asks for, in order. */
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

    // ------------------------------------------------------------- guests

    /** @return array<string, array{0: string}> */
    public static function adminPages(): array
    {
        return [
            'dashboard' => ['admin.dashboard'],
            'products' => ['admin.products.index'],
            'new product' => ['admin.products.create'],
            'categories' => ['admin.categories.index'],
            'media library' => ['media.index'],
            'orders' => ['admin.orders.index'],
            'customers' => ['admin.customers.index'],
            'customer groups' => ['admin.customer-groups.index'],
            'pages' => ['admin.pages.index'],
            'extensions' => ['admin.extensions.index'],
            'settings' => ['admin.settings.index'],
            'users' => ['admin.users.index'],
            'profile' => ['admin.profile.edit'],
            'kit specimen' => ['ui.specimen'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('adminPages')]
    public function test_a_guest_is_sent_to_sign_in_from_every_admin_page(string $route): void
    {
        $this->assertTrue(Route::has($route), "{$route} is not a route");

        $this->get(route($route))->assertRedirect(route('login'));
    }

    // ------------------------------------------------------------- the frame

    public function test_the_media_library_draws_its_own_header_in_the_kit_frame(): void
    {
        $entries = $this->recordViteEntries();
        $this->actingAs($this->admin());

        // The library's view is shared with another app and draws its own head, so the frame
        // (config('media.layout')) is asked to draw none: one header, one title.
        $html = $this->get(route('media.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<div class="shell" data-shell>', $html);
        $this->assertStringContainsString('<aside class="nav" id="admin-nav"', $html);
        $this->assertStringContainsString('<meta name="csrf-token"', $html);
        $this->assertStringContainsString('<title>Media library</title>', $html);
        $this->assertSame(1, substr_count($html, 'class="phead"'));
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertSame(1, substr_count($html, 'id="admin-confirm"'));
        $this->assertSame(1, substr_count($html, 'id="admin-toasts"'));
        // The library's own entries come first, then the frame's.
        $this->assertSame(
            ['resources/css/media-library/media-library.css', 'resources/js/media-library/index.js', 'resources/css/ui/admin.css', 'resources/js/ui/admin.js', 'resources/css/pages/frame.css', 'resources/js/admin/admin.js', 'resources/js/app.js'],
            $entries->all,
        );
    }

    public function test_no_admin_page_renders_the_older_chrome(): void
    {
        // The older chrome put a page's content in a .v-admin wrapper with the older admin
        // stylesheets scoped to it. Every admin page now sits straight in the kit's region and
        // loads none of them.
        $this->assertFileDoesNotExist(resource_path('views/components/admin/chrome.blade.php'));
        $this->assertFileDoesNotExist(resource_path('views/components/admin/shell.blade.php'));
        $this->assertDirectoryDoesNotExist(resource_path('css/admin'));
        // What the app adds to the kit's frame keeps the rule Alpine's x-cloak relies on.
        $this->assertStringContainsString('[x-cloak] { display: none !important; }', (string) file_get_contents(resource_path('css/pages/frame.css')));

        $this->actingAs($this->admin());
        foreach (self::adminPages() as [$route]) {
            if ($route === 'ui.specimen') {
                continue;
            }
            $html = $this->get(route($route))->assertOk()->getContent();

            $this->assertStringNotContainsString('class="v-admin"', $html, "{$route} wraps its content in the older chrome");
            $this->assertStringContainsString('<div class="shell" data-shell>', $html, $route);
        }
    }

    public function test_a_kit_page_draws_its_header_in_the_frame_and_keeps_the_shared_pieces(): void
    {
        $entries = $this->recordViteEntries();
        $this->actingAs($this->admin());
        Product::create(['store_id' => 1, 'name' => 'Demo Mug', 'slug' => 'demo-mug', 'price' => 10]);

        $html = $this->get(route('admin.products.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<div class="shell" data-shell>', $html);
        $this->assertStringContainsString('<meta name="csrf-token"', $html);
        $this->assertStringContainsString('<title>Products</title>', $html);
        // The layout draws the page header: the title once, the count line and the action.
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringContainsString('<h1 class="phead__title">Products</h1>', $html);
        $this->assertStringContainsString('<p class="phead__line">1 product.</p>', $html);
        $this->assertStringContainsString('<div class="phead__acts">', $html);
        // Its content sits straight in the kit's region, and so does the palette.
        $this->assertStringNotContainsString('class="v-admin"', $html);
        $this->assertStringContainsString('x-data="vPalette(', $html);
        $this->assertSame(1, substr_count($html, 'id="admin-confirm"'));
        $this->assertSame(1, substr_count($html, 'id="admin-toasts"'));
        $this->assertStringContainsString('View store', $html);
        $this->assertSame(
            ['resources/css/ui/admin.css', 'resources/js/ui/admin.js', 'resources/css/pages/frame.css', 'resources/js/admin/admin.js', 'resources/js/app.js', 'resources/css/pages/products.css', 'resources/js/pages/products.js'],
            $entries->all,
        );
    }

    public function test_the_account_menu_links_the_profile_password_and_sign_out(): void
    {
        $this->actingAs($this->admin());

        $html = $this->get(route('admin.dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('href="' . route('admin.profile.edit') . '"', $html);
        $this->assertStringContainsString('data-open="account-password"', $html);
        $this->assertStringContainsString('action="' . route('password.update') . '"', $html);
        $this->assertStringContainsString('<form method="POST" action="' . route('logout') . '">', $html);
    }

    public function test_the_header_search_opens_the_command_palette(): void
    {
        $this->actingAs($this->admin());

        $html = $this->get(route('admin.orders.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<button type="button" class="header__search" aria-label="Search products, orders, customers" data-search>', $html);
        $this->assertStringContainsString('<kbd class="header__search-hint">Ctrl K</kbd>', $html);
        $this->assertStringContainsString('x-data="vPalette(', $html);
        $this->assertStringContainsString(
            "document.addEventListener('ui:search', () => this.show());",
            (string) file_get_contents(resource_path('js/admin/admin.js')),
        );
    }

    public function test_the_sign_in_page_has_no_search(): void
    {
        User::factory()->create();

        $this->get(route('login'))->assertOk()->assertDontSee('header__search', false);
    }

    public function test_a_success_flash_reaches_the_kit_toasts(): void
    {
        $this->actingAs($this->admin());

        $html = $this->withSession(['success' => 'Product <b>saved</b>.'])
            ->get(route('admin.products.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<div hidden data-flash-toast="good">Product &lt;b&gt;saved&lt;/b&gt;.</div>', $html);
    }

    // ------------------------------------------------------------- nav counts

    public function test_fulfillment_shows_the_count_of_orders_to_pack(): void
    {
        $this->enable('courier-fulfillment');
        $toPack = OrderStatus::create(['store_id' => 1, 'name' => 'Processing', 'sort_order' => 1]);
        $shipped = OrderStatus::create(['store_id' => 1, 'name' => 'Shipped', 'sort_order' => 2]);
        PlacementMap::put($toPack->id, 'to_pack');
        foreach ([$toPack, $toPack, $toPack, $shipped] as $status) {
            Order::create([
                'store_id' => 1,
                'order_status_id' => $status->id,
                'first_name' => 'Juan',
                'last_name' => 'Dela Cruz',
                'email' => 'juan@example.com',
                'total' => 100,
            ]);
        }
        Cache::forget('admin.nav-badges');
        $this->actingAs($this->admin());

        $entry = $this->navEntry($this->get(route('admin.dashboard'))->assertOk()->getContent(), 'Fulfillment');

        $this->assertStringContainsString('href="' . route('admin.fulfillment.index') . '"', $entry);
        $this->assertStringContainsString('<span aria-hidden="true">3</span><span class="sr-only">3 to pack</span>', $entry);
    }

    public function test_an_entry_with_nothing_waiting_shows_no_count(): void
    {
        $this->enable('courier-fulfillment');
        Cache::forget('admin.nav-badges');
        $this->actingAs($this->admin());

        $entry = $this->navEntry($this->get(route('admin.dashboard'))->assertOk()->getContent(), 'Fulfillment');

        $this->assertStringNotContainsString('nav__count', $entry);
    }

    // ------------------------------------------------------------- the current entry

    public function test_a_record_page_lights_its_entry_and_opens_its_group(): void
    {
        $product = Product::create(['store_id' => 1, 'name' => 'Demo Lamp', 'slug' => 'demo-lamp', 'price' => 1000]);
        $this->actingAs($this->admin());

        $html = $this->get(route('admin.products.edit', $product))->assertOk()->getContent();

        $products = $this->navEntry($html, 'Products');
        $this->assertStringContainsString('is-active', $products);
        $this->assertStringContainsString('aria-current="page"', $products);

        $catalog = $this->navEntry($html, 'Catalog');
        $this->assertStringContainsString('is-trail', $catalog);
        $this->assertStringContainsString('aria-expanded="true"', $catalog);

        // Only one entry is current, and other groups stay closed.
        $this->assertSame(1, substr_count($this->sidebar($html), 'aria-current="page"'));
        $this->assertStringContainsString('aria-expanded="false"', $this->navEntry($html, 'Sales'));
    }

    public function test_an_entry_whose_label_differs_from_its_address_is_still_lit(): void
    {
        $this->actingAs($this->admin());

        $html = $this->get(route('admin.customer-groups.create'))->assertOk()->getContent();

        $this->assertStringContainsString('aria-current="page"', $this->navEntry($html, 'Customer Groups'));
        $this->assertStringNotContainsString('aria-current', $this->navEntry($html, 'Customers'));
    }

    public function test_every_settings_page_lights_settings(): void
    {
        $this->actingAs($this->admin());

        $html = $this->get(route('admin.users.index'))->assertOk()->getContent();

        $this->assertStringContainsString('aria-current="page"', $this->navEntry($html, 'Settings'));
        $this->assertSame(1, substr_count($this->sidebar($html), 'aria-current="page"'));
    }

    public function test_an_extension_page_lights_the_entry_it_put_in_a_work_group(): void
    {
        $this->enable('seo');
        $this->actingAs($this->admin());

        $html = $this->get(route('admin.extensions.seo.review'))->assertOk()->getContent();

        $this->assertStringContainsString('aria-current="page"', $this->navEntry($html, 'SEO'));
        $this->assertStringContainsString('is-trail', $this->navEntry($html, 'Marketing'));
        $this->assertStringNotContainsString('is-trail', $this->navEntry($html, 'Extensions'));
    }

    public function test_a_page_served_under_its_extension_folder_lights_its_own_entry(): void
    {
        $this->enable('courier-fulfillment');
        $this->actingAs($this->admin());

        $html = $this->get(route('admin.fulfillment.index'))->assertOk()->getContent();

        $this->assertStringContainsString('aria-current="page"', $this->navEntry($html, 'Fulfillment'));
        $this->assertStringNotContainsString('is-trail', $this->navEntry($html, 'Extensions'));
        $this->assertSame(1, substr_count($this->sidebar($html), 'aria-current="page"'));
    }

    public function test_a_page_outside_the_menu_lights_nothing(): void
    {
        $this->actingAs($this->admin());

        $html = $this->get(route('admin.profile.edit'))->assertOk()->getContent();

        $this->assertStringNotContainsString('aria-current="page"', $html);
        $this->assertStringNotContainsString('is-trail', $html);
    }

    // ------------------------------------------------------------- change password

    public function test_a_wrong_current_password_from_the_dialog_answers_in_the_default_bag(): void
    {
        $user = $this->admin();
        $this->actingAs($user);

        $this->from(route('admin.dashboard'))
            ->put(route('password.update'), [
                '_form' => 'account-password-form',
                'current_password' => 'not-the-password',
                'password' => 'new-password-2026',
                'password_confirmation' => 'new-password-2026',
            ])
            ->assertRedirect(route('admin.dashboard'))
            ->assertSessionHasErrors('current_password');

        // Back on the page, the dialog opens on load and shows the error.
        $html = $this->get(route('admin.dashboard'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('~<div class="overlay" id="account-password" hidden data-open-on-load>~', $html);
        $this->assertMatchesRegularExpression('~id="f-current-password"[^>]*aria-invalid="true"~', $html);
        $this->assertStringContainsString('id="f-current-password-error"', $html);

        $this->assertTrue(Hash::check('current-password', $user->refresh()->password));
    }

    public function test_the_dialog_changes_the_password_and_says_so(): void
    {
        $user = $this->admin();
        $this->actingAs($user);

        $this->from(route('admin.orders.index'))
            ->put(route('password.update'), [
                '_form' => 'account-password-form',
                'current_password' => 'current-password',
                'password' => 'new-password-2026',
                'password_confirmation' => 'new-password-2026',
            ])
            ->assertRedirect(route('admin.orders.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Password changed.');

        $this->assertTrue(Hash::check('new-password-2026', $user->refresh()->password));
    }

    public function test_the_profile_page_form_keeps_its_own_error_bag(): void
    {
        $this->actingAs($this->admin());

        $this->from(route('admin.profile.edit'))
            ->put(route('password.update'), [
                'current_password' => 'not-the-password',
                'password' => 'new-password-2026',
                'password_confirmation' => 'new-password-2026',
            ])
            ->assertSessionHasErrorsIn('updatePassword', 'current_password');

        // Its error stays on the profile page; the dialog stays closed.
        $html = $this->get(route('admin.profile.edit'))->assertOk()->getContent();
        $this->assertStringContainsString('<div class="overlay" id="account-password" hidden>', $html);
        $this->assertMatchesRegularExpression('~id="profile-current-password"[^>]*aria-invalid="true"~', $html);
        $this->assertStringContainsString('id="profile-current-password-error"', $html);
        $this->assertStringNotContainsString('id="f-current-password-error"', $html);
    }

    // ------------------------------------------------------------- brand and sign-in

    public function test_the_sign_in_page_shows_the_application_logo_until_the_store_uploads_one(): void
    {
        User::factory()->create();
        Setting::updateOrCreate(['group' => 'identity', 'key' => 'site_name'], ['value' => 'Demo Store']);
        Setting::updateOrCreate(['group' => 'identity', 'key' => 'logo'], ['value' => null]);
        app(ThemeService::class)->clearCache();
        StoreIdentity::flush();
        $entries = $this->recordViteEntries();

        $html = $this->get(route('login'))->assertOk()->getContent();

        $this->assertStringContainsString('<img class="auth__logo" src="' . asset('images/brand/ventacart-logo.png') . '" alt="Demo Store">', $html);
        $this->assertStringContainsString('<h1 class="auth__title">Sign in</h1>', $html);
        $this->assertStringContainsString('<title>Sign in: Demo Store</title>', $html);
        $this->assertStringNotContainsString('class="nav"', $html);
        // The kit's stylesheet and script and the page's layout only; none
        // of the older admin bundles.
        $this->assertSame(['resources/css/ui/admin.css', 'resources/js/ui/admin.js'], $entries->all);
    }

    public function test_the_sign_in_page_shows_only_the_logo_while_the_store_name_is_blank(): void
    {
        User::factory()->create();
        Setting::updateOrCreate(['group' => 'identity', 'key' => 'site_name'], ['value' => null]);
        Setting::updateOrCreate(['group' => 'identity', 'key' => 'logo'], ['value' => null]);
        app(ThemeService::class)->clearCache();
        StoreIdentity::flush();

        $html = $this->get(route('login'))->assertOk()->getContent();

        $this->assertStringContainsString('<img class="auth__logo" src="' . asset('images/brand/ventacart-logo.png') . '"', $html);
        $this->assertStringNotContainsString('auth__name', $html);
    }

    public function test_forgot_password_sits_below_the_sign_in_form(): void
    {
        User::factory()->create();
        $html = $this->get(route('login'))->assertOk()->getContent();

        $this->assertStringNotContainsString('auth-check', $html);
        $this->assertMatchesRegularExpression(
            '~</form>\s*<p class="auth__links"><a class="link" href="' . preg_quote(route('password.request'), '~') . '">Forgot password\?</a></p>~',
            $html
        );
    }

    public function test_the_sign_in_pages_carry_no_explanatory_line(): void
    {
        User::factory()->create();
        foreach ([route('login'), route('password.request')] as $url) {
            $this->assertStringNotContainsString('auth__line', $this->get($url)->assertOk()->getContent(), $url);
        }
    }

    public function test_the_sign_in_page_shows_the_store_logo(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('identity/logo.png', 'binary');
        User::factory()->create();
        Setting::updateOrCreate(['group' => 'identity', 'key' => 'site_name'], ['value' => 'Demo Store']);
        Setting::updateOrCreate(['group' => 'identity', 'key' => 'logo'], ['value' => 'identity/logo.png']);
        app(ThemeService::class)->clearCache();
        StoreIdentity::flush();

        $html = $this->get(route('login'))->assertOk()->getContent();

        $this->assertStringContainsString('<img class="auth__logo" src="' . asset('storage/identity/logo.png') . '" alt="Demo Store">', $html);
        $this->assertStringContainsString('<span class="auth__name">Demo Store</span>', $html);
    }

    public function test_a_failed_sign_in_shows_its_error_on_the_field(): void
    {
        User::factory()->create(['username' => 'demo-admin']);

        $this->from(route('login'))->post(route('login'), ['username' => 'demo-admin', 'password' => 'wrong'])
            ->assertRedirect(route('login'));

        $html = $this->get(route('login'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('~<p class="field__error" id="f-username-error">~', $html);
        $this->assertStringContainsString('value="demo-admin"', $html);
    }

    public function test_the_sign_in_pages_use_the_kit_auth_pattern(): void
    {
        User::factory()->create();

        foreach ([route('login'), route('password.request'), route('password.reset', 'a-token')] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('<body class="auth">', $html, $url);
            $this->assertStringContainsString('class="auth__panel"', $html, $url);
            $this->assertStringContainsString('class="btn btn--primary auth__submit"', $html, $url);
            $this->assertStringNotContainsString('v-control', $html, $url);
        }
    }

    /** A page under a menu's page has a Back button to it; the menu's own page has none. */
    public function test_only_pages_under_a_menu_page_have_a_back_button(): void
    {
        $this->actingAs(User::factory()->role(Role::SUPER_ADMIN)->create());

        $this->get(route('admin.products.create'))->assertOk()
            ->assertSee('<a class="phead__back" href="' . route('admin.products.index') . '" data-back>', false);
        foreach (['admin.products.index', 'admin.extensions.index', 'admin.extensions.modules', 'admin.extensions.order-totals'] as $home) {
            $this->get(route($home))->assertOk()->assertDontSee('data-back', false);
        }
    }
}
