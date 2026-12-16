<?php

namespace App\Http\Controllers\Admin\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Storefront\HomeSectionMoveRequest;
use App\Http\Requests\Admin\Storefront\HomeSectionProductSearchRequest;
use App\Http\Requests\Admin\Storefront\HomeSectionRequest;
use App\Models\Brand;
use App\Models\HomeSection;
use App\Models\Product;
use App\Services\ThemeService;
use App\Support\CategoryTree;
use App\Support\Images\BannerSize;
use App\Support\Media\MediaUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * The home page list of the active theme: its sections in order, adding one
 * of a type, editing, moving up or down, and deleting. Every page works on the
 * active theme's list only; a section of another theme is not found here.
 */
class HomePageController extends Controller
{
    public function __construct(private readonly ThemeService $themes)
    {
    }

    public function index(): View
    {
        $theme = $this->theme();
        $sections = HomeSection::forTheme($theme)->orderBy('sort_order')->orderBy('id')->get();

        return view('admin.storefront.home-page.index', [
            'sections' => $sections,
            'themeName' => $this->themeName($theme),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $type = $request->query('type');
        if (! is_string($type) || ! array_key_exists($type, HomeSection::TYPES)) {
            return redirect()->route('admin.home-page.index');
        }

        $section = new HomeSection(['type' => $type, 'is_enabled' => true, 'settings' => $this->startingSettings($type)]);

        return view('admin.storefront.home-page.form', $this->formData($section));
    }

    public function store(HomeSectionRequest $request): RedirectResponse
    {
        $theme = $this->theme();

        $section = DB::transaction(function () use ($request, $theme) {
            // Locked so two sections added at once do not take the same place.
            $last = HomeSection::forTheme($theme)->lockForUpdate()->max('sort_order');

            return HomeSection::create($request->sectionData() + [
                'theme' => $theme,
                'sort_order' => (int) $last + 1,
            ]);
        });

        return redirect()->route('admin.home-page.edit', $section)
            ->with('success', $section->typeLabel().' added.');
    }

    public function edit(HomeSection $section): View
    {
        $this->ensureActiveTheme($section);

        return view('admin.storefront.home-page.form', $this->formData($section));
    }

    public function update(HomeSectionRequest $request, HomeSection $section): RedirectResponse
    {
        $this->ensureActiveTheme($section);

        $section->update($request->sectionData());

        return redirect()->route('admin.home-page.edit', $section)
            ->with('success', $section->typeLabel().' saved.');
    }

    public function move(HomeSectionMoveRequest $request, HomeSection $section): RedirectResponse
    {
        $this->ensureActiveTheme($section);
        $up = $request->validated('direction') === 'up';

        DB::transaction(function () use ($section, $up) {
            // Renumber the whole list while it is locked: older lists may hold
            // equal or missing numbers, and a swap needs two distinct places.
            $ids = HomeSection::forTheme($section->theme)
                ->orderBy('sort_order')->orderBy('id')
                ->lockForUpdate()
                ->pluck('id')->all();

            $at = array_search($section->id, $ids, true);
            $to = $up ? $at - 1 : $at + 1;
            if ($at === false || ! isset($ids[$to])) {
                return;
            }

            [$ids[$at], $ids[$to]] = [$ids[$to], $ids[$at]];

            foreach ($ids as $position => $id) {
                HomeSection::whereKey($id)->update(['sort_order' => $position + 1]);
            }
        });

        // The writes above skip model events, so the storefront cache is cleared here.
        \App\Support\HomePage::forget();

        return redirect()->route('admin.home-page.index')
            ->with('success', $section->typeLabel().' moved '.($up ? 'up.' : 'down.'));
    }

    public function destroy(HomeSection $section): RedirectResponse
    {
        $this->ensureActiveTheme($section);

        $section->delete();

        return redirect()->route('admin.home-page.index')
            ->with('success', $section->typeLabel().' deleted.');
    }

    /** Products for the hand-picked row's picker: id, name and SKU, by name or SKU. */
    public function products(HomeSectionProductSearchRequest $request): JsonResponse
    {
        $term = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $request->validated('q'));

        $products = Product::query()
            ->where(fn ($q) => $q->where('name', 'like', '%'.$term.'%')->orWhere('sku', 'like', '%'.$term.'%'))
            ->orderByDesc('is_active')->orderBy('name')
            ->limit(15)
            ->get(['id', 'name', 'sku', 'is_active']);

        return response()->json([
            'success' => true,
            'data' => $products->map(fn (Product $product) => [
                'id' => (int) $product->id,
                'name' => (string) $product->name,
                'sku' => (string) ($product->sku ?? ''),
                'active' => (bool) $product->is_active,
            ])->values(),
        ]);
    }

    /** @return array<string, mixed> */
    private function formData(HomeSection $section): array
    {
        $data = [
            'section' => $section,
            'themeName' => $this->themeName($this->theme()),
            'categoryOptions' => [],
            'brandOptions' => [],
            'pickedProducts' => collect(),
            'slideUrls' => [],
            'photoSizes' => [],
        ];

        if (in_array($section->type, [HomeSection::TYPE_PRODUCTS, HomeSection::TYPE_CATEGORIES], true)) {
            $data['categoryOptions'] = CategoryTree::options();
        }

        if ($section->type === HomeSection::TYPE_BRANDS) {
            $data['brandOptions'] = Brand::query()->orderBy('sort_order')->orderBy('name')
                ->get(['id', 'name', 'image', 'is_active'])
                ->map(fn (Brand $brand) => [
                    'id' => (int) $brand->id,
                    'name' => (string) $brand->name,
                    'note' => implode(', ', array_filter([$brand->image ? null : 'no logo', $brand->is_active ? null : 'off'])),
                ])->all();
        }

        if ($section->type === HomeSection::TYPE_PRODUCTS) {
            // After a failed save the form shows what was sent, not what is stored.
            $ids = array_values(array_filter(array_map('intval', (array) old('product_ids', $section->setting('product_ids', [])))));
            $position = array_flip($ids);
            $data['pickedProducts'] = $ids === [] ? collect() : Product::whereIn('id', $ids)
                ->get(['id', 'name', 'sku', 'is_active'])
                ->sortBy(fn (Product $product) => $position[$product->id] ?? PHP_INT_MAX)
                ->values();
        }

        // A slider's slides and a banner row's banners: each photo's preview and its own size,
        // for the size label beside it. After a failed save, what was sent.
        $list = match ($section->type) {
            HomeSection::TYPE_SLIDER => 'slides',
            HomeSection::TYPE_BANNERS => 'banners',
            default => null,
        };
        if ($list !== null) {
            $items = old($list, $section->setting($list, []));
            $paths = [];
            foreach ((array) $items as $item) {
                $path = is_array($item) ? ($item['image'] ?? null) : null;
                if (is_string($path) && $path !== '') {
                    $paths[] = $path;
                    $data['slideUrls'][$path] = MediaUrl::for($path);
                }
            }
            $data['photoSizes'] = BannerSize::measure($paths);
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function startingSettings(string $type): array
    {
        return match ($type) {
            HomeSection::TYPE_PRODUCTS => ['source' => 'latest', 'limit' => HomeSection::LIMIT_DEFAULT, 'product_ids' => []],
            HomeSection::TYPE_SLIDER => ['slides' => []] + BannerSize::defaults(HomeSection::TYPE_SLIDER),
            HomeSection::TYPE_BANNERS => ['banners' => []] + BannerSize::defaults(HomeSection::TYPE_BANNERS),
            HomeSection::TYPE_CATEGORIES => ['category_ids' => []],
            HomeSection::TYPE_BRANDS => ['brand_ids' => []],
            default => [],
        };
    }

    private function theme(): string
    {
        return $this->themes->getActiveTheme();
    }

    private function themeName(string $theme): string
    {
        $meta = $this->themes->getAvailableThemes()[$theme] ?? [];

        return is_string($meta['name'] ?? null) && $meta['name'] !== '' ? $meta['name'] : Str::headline($theme);
    }

    private function ensureActiveTheme(HomeSection $section): void
    {
        abort_unless($section->theme === $this->theme(), 404);
    }
}
