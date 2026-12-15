<?php

namespace Themes\Xelga\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Themes\Xelga\Panel\PanelCss;
use Themes\Xelga\Panel\PanelItems;
use Themes\Xelga\Panel\PanelMenu;
use Themes\Xelga\Panel\PanelTypes;

/**
 * The theme panel's pages: the list and editor of one kind of saved item,
 * or, for a part not built yet, a page that says so. Opening a page changes
 * nothing; the editor saves through PanelItemController.
 */
class PanelController extends Controller
{
    public function index(): RedirectResponse
    {
        return redirect()->route('admin.xelga.panel.show', ['section' => 'variables', 'page' => 'breakpoints']);
    }

    public function show(Request $request, PanelItems $items, string $section, ?string $page = null): Response|RedirectResponse
    {
        $menu = PanelMenu::section($section);
        abort_if($menu === null, 404);
        $pages = PanelMenu::pagesOf($menu);
        if ($page === null) {
            // A menu with one page opens it at the menu's own address.
            if (count($pages) === 1) {
                $only = PanelTypes::bySlug($section, $pages[0]['slug']);

                return $this->page($menu, $pages[0], $only === null ? null : $this->boot($request, $items, $only));
            }

            return redirect()->route('admin.xelga.panel.show', ['section' => $section, 'page' => $pages[0]['slug']]);
        }
        $current = collect($pages)->firstWhere('slug', $page);
        abort_if($current === null || count($pages) === 1, 404);

        $type = PanelTypes::bySlug($section, $page);
        if ($type === null) {
            return $this->page($menu, $current, null);
        }

        return $this->page($menu, $current, $this->boot($request, $items, $type));
    }

    /** The stylesheet the store will use, for checking it while it is not live yet. */
    public function stylesheet(PanelCss $css): Response
    {
        return response($css->css(), 200, [
            'Content-Type' => 'text/css; charset=utf-8',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function page(array $section, array $page, ?array $boot): Response
    {
        $view = $boot === null ? 'xelga::panel.later' : 'xelga::panel.workspace';

        return response()
            ->view($view, ['section' => $section, 'current' => $page, 'boot' => $boot, 'menu' => PanelMenu::sections()])
            ->header('Cache-Control', 'no-store, private');
    }

    /** Core's two menus as the store draws them, read only: label, kind and children. */
    private function storeMenus(): array
    {
        $shape = function (array $nodes) use (&$shape): array {
            return array_map(fn (array $n) => ['label' => (string) ($n['label'] ?? ''), 'type' => (string) ($n['type'] ?? ''), 'children' => $shape((array) ($n['children'] ?? []))], $nodes);
        };
        $out = [];
        foreach (PanelTypes::STORE_MENUS as $ref => [$key, $label]) {
            $out[$ref] = ['label' => $label, 'items' => $shape(\App\Support\NavTree::for($key))];
        }

        return $out;
    }

    /** What a menu item can point at: categories (nested names), information pages. */
    private function menuTargets(): array
    {
        return [
            'categories' => \App\Models\Category::query()->orderBy('name')->get(['id', 'name'])->map(fn ($c) => ['id' => (int) $c->id, 'name' => (string) $c->name])->all(),
            'pages' => \App\Models\Page::query()->orderBy('title')->get(['id', 'title'])->map(fn ($p) => ['id' => (int) $p->id, 'name' => (string) $p->title])->all(),
        ];
    }

    /** Module types by key with their label and group, in menu order (for the "+ Module" picker). */
    private function moduleTypes(): array
    {
        $out = [];
        $group = '';
        foreach (PanelMenu::section('modules')['pages'] as $p) {
            if (! empty($p['heading'])) {
                $group = $p['label'];

                continue;
            }
            $out[$p['slug']] = ['label' => $p['label'], 'group' => $group];
        }

        return $out;
    }

    private function boot(Request $request, PanelItems $items, array $type): array
    {
        $styles = [];
        foreach (PanelTypes::all() as $key => $t) {
            if (PanelTypes::isSchema($key)) {
                $styles[$key] = PanelTypes::styleGroups($key);
            }
        }
        foreach (['footer', 'row', 'column', 'status'] as $part) {
            $styles[$part] = PanelTypes::styleGroups($part);
        }
        $starting = ['__status' => PanelTypes::schemaDefaults('status')];
        foreach (array_keys(PanelTypes::all()) as $key) {
            $starting[$key] = PanelTypes::starting($key);
        }
        $selected = $request->query('item');

        return [
            'type' => $type['key'],
            'selected' => is_string($selected) && ctype_digit($selected) ? (int) $selected : null,
            'types' => PanelTypes::all(),
            'styles' => $styles,
            'starting' => $starting,
            'roles' => PanelTypes::ROLES,
            'screens' => array_map(fn ($s) => ['label' => $s[0], 'max' => $s[1]], PanelTypes::SCREENS),
            'icons' => \Themes\Xelga\Panel\StoreIcons::all(),
            'tabs' => ['header' => PanelTypes::tabs('header')],
            'new_row' => PanelTypes::newRow(),
            'new_column' => PanelTypes::newColumn(12),
            'pick_url' => route('admin.xelga.pick', ['kind' => '__kind__']),
            'media_base' => rtrim((string) parse_url(\Illuminate\Support\Facades\Storage::disk((string) config('media.disk', 'public'))->url('x'), PHP_URL_PATH), 'x'),
            'module_types' => $this->moduleTypes(),
            'module_type_keys' => collect(PanelTypes::all())->filter(fn ($t) => $t['store'] === PanelTypes::STORE_MODULE)->map(fn ($t) => ['label' => $t['label'], 'group' => $t['group']])->all(),
            'store_menus' => $this->storeMenus(),
            'customer_groups' => \App\Models\CustomerGroup::query()->orderBy('name')->get(['id', 'name'])->map(fn ($g) => ['id' => (int) $g->id, 'name' => (string) $g->name])->all(),
            'targets' => $type['key'] === 'theme_menu' ? $this->menuTargets() : null,
            'px' => array_map(fn ($p) => ['min' => $p[0], 'max' => $p[1], 'message' => $p[2]], PanelTypes::PX),
            'fonts' => PanelTypes::fonts(),
            'catalog' => $items->catalog(),
            'urls' => [
                'items' => route('admin.xelga.panel.items.store', ['type' => '__type__']),
                'page' => route('admin.xelga.panel.show', ['section' => '__section__', 'page' => '__page__']),
            ],
        ];
    }
}
