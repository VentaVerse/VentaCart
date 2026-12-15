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
                return $this->page($menu, $pages[0], null);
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

    private function boot(Request $request, PanelItems $items, array $type): array
    {
        $styles = [];
        foreach (PanelTypes::all() as $key => $t) {
            if (PanelTypes::isStyle($key)) {
                $styles[$key] = PanelTypes::styleGroups($key);
            }
        }
        $starting = [];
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
