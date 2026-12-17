@php
    // Resolved before <html> because the tag carries the page type: the
    // preview reads it from there to say which page it is looking at.
    $vPageType = \App\Support\StorefrontPageType::current();

    // The store's accent color, printed as a custom property. Text on it is
    // white or ink, whichever reads better on the color the merchant chose.
    $vAccent = method_exists(\App\Support\StoreIdentity::class, 'accentColor')
        ? \App\Support\StoreIdentity::accentColor()
        : '#2f55e4';
    if (! preg_match('/^#[0-9a-fA-F]{6}$/', $vAccent)) {
        $vAccent = '#2f55e4';
    }
    [$vR, $vG, $vB] = array_map(fn ($hex) => hexdec($hex) / 255, str_split(substr($vAccent, 1), 2));
    $vLinear = fn ($c) => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    $vLuminance = 0.2126 * $vLinear($vR) + 0.7152 * $vLinear($vG) + 0.0722 * $vLinear($vB);
    $vAccentInk = $vLuminance > 0.45 ? '#0d1220' : '#ffffff';

    // The cart panel opens over every page but the cart and the checkout,
    // which show the cart themselves; there the cart icon is a plain link.
    $vCartPanel = ! request()->routeIs('cart.index', 'checkout.index');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" style="--accent: {{ $vAccent }}; --accent-ink: {{ $vAccentInk }}"@if ($vPageType) data-page-type="{{ $vPageType }}"@endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#ffffff">

    <title>{{ $pageTitle }}</title>

    @if ($metaDescription)
        <meta name="description" content="{{ $metaDescription }}">
    @elseif (!empty($defaultMetaDescription))
        <meta name="description" content="{{ $defaultMetaDescription }}">
    @endif
    @if (!empty($defaultMetaKeywords))
        <meta name="keywords" content="{{ $defaultMetaKeywords }}">
    @endif
    @if (!empty($googleSiteVerification))
        <meta name="google-site-verification" content="{{ $googleSiteVerification }}">
    @endif

    @php
        // The controller's canonical wins. Otherwise listing noise (sort,
        // filters) is dropped so one listing is indexed under one address;
        // the page number stays, since each page lists different products.
        $vCanonical = $canonical ?? (function () {
            $allowed = collect(request()->query())->only(['page'])->filter();
            $base = url()->current();
            return $allowed->isEmpty() ? $base : $base . '?' . http_build_query($allowed->all());
        })();
    @endphp
    <link rel="canonical" href="{{ $vCanonical }}">
    @isset($robotsMeta)
        <meta name="robots" content="{{ $robotsMeta }}">
    @endisset

    <meta property="og:site_name" content="{{ $siteName }}">
    @hasSection('og_title')
        <meta property="og:title" content="@yield('og_title')">
    @else
        <meta property="og:title" content="{{ $ogTitle ?? $pageTitle }}">
    @endif
    @hasSection('og_description')
        <meta property="og:description" content="@yield('og_description')">
    @elseif (!empty($ogDescription ?? $metaDescription ?? ''))
        <meta property="og:description" content="{{ $ogDescription ?? $metaDescription }}">
    @endif
    @hasSection('og_image')
        <meta property="og:image" content="@yield('og_image')">
    @endif
    <meta property="og:type" content="website">
    <meta name="twitter:card" content="summary_large_image">

    @if ($vFavicon = \App\Support\StoreIdentity::faviconUrl())
        <link rel="icon" href="{{ $vFavicon }}">
    @endif

    @php $vTheme = app(\App\Services\ThemeService::class)->getActiveTheme(); @endphp
    @vite([
        'resources/themes/' . $vTheme . '/css/theme.css',
        'resources/themes/' . $vTheme . '/js/theme.js',
    ])

    <script>
        window.__countryIso2Map = @json(\App\Models\Country::where('is_active', true)->pluck('iso2', 'id'));
        window.__phoneCodes = @json(\App\Models\Country::where('is_active', true)->pluck('phone_code', 'id'));
        window.__addressProviders = @json($addressProviders ?? []);
        window.__wishlist = @json($wishlistIds ?? []);
        window.storageUrl = function (path) {
            if (!path) return '';
            return '/storage/' + path.split('/').map(encodeURIComponent).join('/');
        };
        window.__currency = { symbol: @json((string) $activeCurrency?->symbol), rate: {{ (float) ($activeCurrency?->rate ?? 1) }} };
        window.money = function (amount) {
            return window.__currency.symbol + (Number(amount) * window.__currency.rate).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        };
    </script>
    @stack('head')
</head>
<body class="page-{{ $vPageType ?: 'other' }}">
    @include('partials.icons')
    <a class="skip" href="#main">Skip to content</a>

    @if (session('impersonating_customer_id') && Auth::guard('web')->check())
        <div class="impersonating">
            <div class="wrap">
                <span>
                    Viewing the store as <strong>{{ trim((Auth::guard('customer')->user()->first_name ?? '') . ' ' . (Auth::guard('customer')->user()->last_name ?? '')) }}</strong>
                    ({{ Auth::guard('customer')->user()->customerGroup->name ?? 'No group' }})
                </span>
                <a href="{{ route('admin.impersonate.stop') }}">Back to admin</a>
            </div>
        </div>
    @endif

    @include('partials.header')
    @include('partials.drawer')

    <main id="main">
        {{ $slot }}
    </main>

    @include('partials.footer')

    @if ($vCartPanel)
        @include('partials.cart-panel')
    @endif

    @stack('scripts')
</body>
</html>
