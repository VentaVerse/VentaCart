<?php

namespace App\View\Components;

use App\Models\Setting;
use App\Services\CartService;
use App\Services\ThemeService;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\Component;
use Illuminate\View\View;

class StoreLayout extends Component
{
    public function __construct(
        public ?string $title = null,
        public ?string $metaDescription = null,
    ) {}

    public function render(): View
    {
        $theme = app(ThemeService::class);
        $cartService = app(CartService::class);

        $siteName = \App\Support\StoreIdentity::name();

        // Load general SEO settings
        $seoDefaults = Cache::remember('general_seo_defaults', 3600, function () {
            return Setting::where('group', 'general')
                ->whereIn('key', ['default_meta_title', 'default_meta_description', 'default_meta_keywords', 'google_site_verification'])
                ->pluck('value', 'key')
                ->toArray();
        });

        $pageTitle = $this->title
            ? "{$this->title} - {$siteName}"
            : ($seoDefaults['default_meta_title'] ?? $siteName);

        $wishlistIds = app(\App\Services\WishlistService::class)->ids();
        $cart = $cartService->summary();

        // Worked out once: the same bundle is shared with every view the
        // page draws (a theme's partials read it) and handed to the layout.
        $bundle = [
            'siteName' => $siteName,
            // The store menu (categories switched on for it) and the footer
            // links (pages switched on for it), resolved for drawing.
            'navTree' => \App\Support\NavTree::for(\App\Support\NavTree::MAIN),
            'footerLinks' => \App\Support\NavTree::footer(),
            'currencies' => $theme->getActiveCurrencies(),
            'defaultCurrency' => $theme->getDefaultCurrency(),
            'activeCurrency' => $theme->getActiveCurrency(),
            'cartCount' => $cart['count'],
            'cartSubtotal' => $cart['subtotal'],
            'customerLoggedIn' => auth('customer')->check(),
            'customerUser' => auth('customer')->user(),
            'wishlistIds' => $wishlistIds,
            'wishlistCount' => count($wishlistIds),
        ];

        \Illuminate\Support\Facades\View::share($bundle);

        return view('layouts.store', $bundle + [
            'theme' => $theme,
            'pageTitle' => $pageTitle,
            'defaultMetaDescription' => $seoDefaults['default_meta_description'] ?? '',
            'defaultMetaKeywords' => $seoDefaults['default_meta_keywords'] ?? '',
            'googleSiteVerification' => $seoDefaults['google_site_verification'] ?? '',
        ]);
    }
}
