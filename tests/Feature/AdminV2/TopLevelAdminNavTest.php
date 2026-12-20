<?php

namespace Tests\Feature\AdminV2;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Services\ExtensionManager;
use App\Services\ThemeService;
use App\Support\AdminNav;
use App\Support\AdminShell;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Tests\Support\UsesSampleTheme;
use Tests\TestCase;

/**
 * A package may put an entry at the top level of the admin menu, directly
 * after another top-level entry (Dashboard), and make it a dropdown of its
 * own links, one level of which may open further.
 */
class TopLevelAdminNavTest extends TestCase
{
    use RefreshDatabase;
    use UsesSampleTheme;

    private string $prefix;

    protected function setUp(): void
    {
        parent::setUp();
        Store::create(['id' => 1, 'name' => 'Demo Store', 'code' => 'demo']);
        app(ExtensionManager::class)->install('theme');
        app(ExtensionManager::class)->bootEnabled();

        // The theme's editor: a page per section, as a theme would register it.
        $this->prefix = trim((string) config('admin.prefix', 'admin'), '/');
        $editor = $this->prefix.'/extensions/theme/sample-two/panel';
        Route::middleware(['web', 'auth'])->group(function () use ($editor) {
            Route::get($editor, fn () => 'ok')->name('admin.sample-panel.index');
            Route::get($editor.'/{section}/{page?}', fn () => response()->json(AdminShell::props(Auth::user())['nav']))
                ->name('admin.sample-panel.show');
        });
        app('router')->getRoutes()->refreshNameLookups();
    }

    /** @param  array<string, mixed>  $extra */
    private function manifest(array $extra = []): array
    {
        $link = fn (string $key, string $label, array $params) => ['key' => $key, 'label' => $label, 'route' => 'admin.sample-panel.show', 'params' => $params];

        return ['admin_nav' => [array_merge([
            'after' => 'dashboard',
            'key' => 'sample-two',
            'label' => 'Sample Two',
            'route' => 'admin.sample-panel.index',
            'icon' => 'layers',
            'children' => [
                $link('variables', 'Variables', ['section' => 'variables']),
                $link('styles', 'Styles', ['section' => 'styles']),
                ['key' => 'blog', 'label' => 'Blog', 'children' => [
                    ['key' => 'orders', 'label' => 'Orders', 'route' => 'admin.orders.index'],
                    ['key' => 'missing', 'label' => 'Missing', 'route' => 'admin.no-such-page'],
                ]],
                ['key' => 'system', 'label' => 'System', 'children' => [
                    $link('settings', 'Settings', ['section' => 'system', 'page' => 'settings']),
                    $link('messages', 'Messages', ['section' => 'system', 'page' => 'messages']),
                ]],
            ],
        ], $extra)]];
    }

    /** @return list<string> the sidebar's top level: ungrouped entries by key, groups by label */
    private function topLevel(?User $user = null): array
    {
        $out = [];
        foreach (AdminNav::groups($user ?? User::factory()->create()) as $group) {
            array_push($out, ...($group['label'] === null ? array_column($group['items'], 'key') : [$group['label']]));
        }

        return $out;
    }

    /** May open the dashboard and edit themes, not orders or any page no permission maps. */
    private function designer(): User
    {
        $role = Role::firstOrCreate(['slug' => 'designer'], ['name' => 'Designer']);
        $role->permissions()->attach([
            Permission::firstOrCreate(['slug' => 'themes.edit'], ['name' => 'Edit themes', 'group' => 'themes'])->id,
            Permission::firstOrCreate(['slug' => 'dashboard.view'], ['name' => 'Dashboard', 'group' => 'dashboard'])->id,
        ]);

        return User::factory()->role('designer')->create();
    }

    private function entry(?User $user = null): ?array
    {
        return AdminNav::visibleItem('sample-two', $user ?? User::factory()->create());
    }

    public function test_a_live_themes_entry_stands_directly_after_dashboard(): void
    {
        $this->installSampleTheme(activate: true, manifest: $this->manifest());

        $this->assertSame(['dashboard', 'sample-two', 'Sales'], array_slice($this->topLevel(), 0, 3));
    }

    public function test_children_keep_their_declared_order_and_one_further_level(): void
    {
        $this->installSampleTheme(activate: true, manifest: $this->manifest());

        $children = $this->entry()['children'];
        $this->assertSame(['Variables', 'Styles', 'Blog', 'System'], array_column($children, 'label'));
        $this->assertSame(['Settings', 'Messages'], array_column($children[3]['children'], 'label'));
        // A link whose route is not registered (its extension is off) is left out.
        $this->assertSame(['Orders'], array_column($children[2]['children'], 'label'));
    }

    public function test_a_child_more_than_one_level_down_is_dropped(): void
    {
        $deep = $this->manifest();
        $deep['admin_nav'][0]['children'][3]['children'][0]['children'] = [['key' => 'x', 'label' => 'X', 'route' => 'admin.dashboard']];
        $this->installSampleTheme(activate: true, manifest: $deep);

        $this->assertSame(['Messages'], array_column($this->entry()['children'][3]['children'], 'label'));
    }

    public function test_children_the_admin_may_not_open_are_hidden(): void
    {
        $this->installSampleTheme(activate: true, manifest: $this->manifest());

        $designer = $this->designer();

        // The sample editor's routes are mapped to nobody, so they show to a super admin only.
        $this->assertNull($this->entry($designer));
        $this->assertNotContains('sample-two', $this->topLevel($designer));
    }

    public function test_a_childs_own_permission_and_an_emptied_label_hide_it(): void
    {
        $this->installSampleTheme(activate: true, manifest: $this->manifest(['route' => 'admin.dashboard', 'children' => [
            ['key' => 'home', 'label' => 'Home', 'route' => 'admin.dashboard'],
            ['key' => 'secret', 'label' => 'Secret', 'route' => 'admin.dashboard', 'permission' => 'secret.view'],
            ['key' => 'blog', 'label' => 'Blog', 'children' => [['key' => 'orders', 'label' => 'Orders', 'route' => 'admin.orders.index']]],
        ]]));
        $designer = $this->designer();

        $this->assertSame(['Home'], array_column($this->entry($designer)['children'], 'label'));
        $this->assertSame(['Home', 'Secret', 'Blog'], array_column($this->entry()['children'], 'label'));
    }

    public function test_an_entry_with_nothing_to_open_is_left_out(): void
    {
        $this->installSampleTheme(activate: true, manifest: $this->manifest(['children' => [
            ['key' => 'missing', 'label' => 'Missing', 'route' => 'admin.no-such-page'],
        ]]));

        $this->assertNotContains('sample-two', $this->topLevel());
    }

    public function test_a_theme_that_is_not_live_or_not_installed_adds_nothing(): void
    {
        $this->makeSampleTheme($this->manifest());
        $this->assertNotContains('sample-two', $this->topLevel());

        $this->installSampleTheme(manifest: $this->manifest());
        $this->assertNotSame($this->sampleTheme, app(ThemeService::class)->getActiveTheme());
        $this->assertNotContains('sample-two', $this->topLevel());
    }

    public function test_the_editor_pages_light_the_entry_and_the_matching_child(): void
    {
        $this->installSampleTheme(activate: true, manifest: $this->manifest());
        $this->actingAs(User::factory()->create());
        $editor = '/'.$this->prefix.'/extensions/theme/sample-two/panel';

        $this->assertSame(['group' => null, 'item' => 'sample-two'], AdminNav::activeItemKey($editor.'/variables/colors'));

        $lit = fn (string $path) => collect($this->getJson($path)->assertOk()->json())->firstWhere('key', 'nav.sample-two');

        // A section's link lights on any of its pages.
        $entry = $lit($editor.'/variables/colors');
        $this->assertNull($entry['url']);
        $this->assertSame('admin.sample-panel.show', $entry['children'][0]['route']);
        $this->assertNull($entry['children'][1]['route']);
        $this->assertNull($entry['route']);

        // The link naming the page lights inside its label.
        $entry = $lit($editor.'/system/messages');
        $system = $entry['children'][3];
        $this->assertSame('nav.sample-two.system', $system['key']);
        $this->assertSame([null, 'admin.sample-panel.show'], array_column($system['children'], 'route'));
        $this->assertSame('nav.sample-two.system.messages', $system['children'][1]['key']);

        // A page no child names opens the dropdown itself.
        $entry = $lit($editor.'/modules');
        $this->assertSame('admin.sample-panel.show', $entry['route']);
        $this->assertSame([], array_filter(array_column($entry['children'], 'route')));
    }

    public function test_the_sidebar_draws_the_dropdown_after_dashboard(): void
    {
        $this->installSampleTheme(activate: true, manifest: $this->manifest());

        $this->actingAs(User::factory()->create())->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSeeInOrder(['>Dashboard<', 'aria-controls="nav-nav-sample-two"', '>Sample Two<', '>Variables<', '>Styles<', '>Blog<', '>Orders<', '>System<', '>Settings<', '>Messages<', '>Sales<'], false);
    }

    public function test_the_command_palette_finds_the_children(): void
    {
        $this->installSampleTheme(activate: true, manifest: $this->manifest());

        $entries = collect(AdminNav::paletteEntries(User::factory()->create()))->where('group', 'Sample Two');
        $this->assertSame(['Variables', 'Styles', 'Blog Orders', 'System Settings', 'System Messages'], $entries->pluck('label')->values()->all());
        $this->assertStringEndsWith('/extensions/theme/sample-two/panel/system/settings', $entries->firstWhere('label', 'System Settings')['url']);
    }
}
