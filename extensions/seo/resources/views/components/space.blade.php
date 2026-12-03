{{-- The SEO pages, listed beside the page in the UI kit's settings shell, inside the kit's admin
     layout: the work (overview, review queue, slugs), each kind of content's meta, the traffic
     pages (Search Console, redirects, 404s) and the setup (strategy and the engine settings).

     active: the list item this page belongs to.
     heading and line: the pane's title and the sentence under it; the item's own by default.
     title: the document title, when it is not the heading. --}}
@props(['title' => 'SEO', 'active' => null, 'heading' => null, 'line' => null])
@php
    $seoUrl = fn (string $name, array $params = []) => route('admin.extensions.seo.'.$name, $params);
    $groups = [
        ['label' => 'Work', 'items' => [
            ['key' => 'dashboard', 'label' => 'Overview', 'line' => 'Meta coverage, the queue and traffic at a glance.', 'icon' => 'dashboard', 'url' => $seoUrl('dashboard'), 'keywords' => ['dashboard', 'health']],
            ['key' => 'review', 'label' => 'Review queue', 'line' => 'Accept or reject waiting suggestions.', 'icon' => 'check-circle', 'url' => $seoUrl('review'), 'keywords' => ['suggestions', 'accept']],
            ['key' => 'slugs', 'label' => 'Slugs', 'line' => 'The address of each product, category, brand and page.', 'icon' => 'link', 'url' => $seoUrl('slugs'), 'keywords' => ['url', 'address']],
        ]],
        ['label' => 'Content', 'items' => [
            ['key' => 'products', 'label' => 'Products', 'line' => 'Product meta titles and descriptions.', 'icon' => 'box', 'url' => $seoUrl('entities', ['type' => 'products'])],
            ['key' => 'categories', 'label' => 'Categories', 'line' => 'Category meta titles and descriptions.', 'icon' => 'folder', 'url' => $seoUrl('entities', ['type' => 'categories'])],
            ['key' => 'brands', 'label' => 'Brands', 'line' => 'Brand meta titles and descriptions.', 'icon' => 'layers', 'url' => $seoUrl('entities', ['type' => 'brands'])],
            ['key' => 'blog', 'label' => 'Blog', 'line' => 'Blog post meta titles and descriptions.', 'icon' => 'file', 'url' => $seoUrl('entities', ['type' => 'blog'])],
            ['key' => 'pages', 'label' => 'Pages', 'line' => 'The home page and store pages.', 'icon' => 'file', 'url' => $seoUrl('entities', ['type' => 'pages']), 'keywords' => ['home page']],
        ]],
        ['label' => 'Traffic', 'items' => [
            ['key' => 'search-console', 'label' => 'Search Console', 'line' => 'Top queries and pages from Google.', 'icon' => 'search', 'url' => $seoUrl('search-console'), 'keywords' => ['google', 'queries']],
            ['key' => 'redirects', 'label' => 'Redirects', 'line' => 'Old addresses sent to new ones.', 'icon' => 'arrow-up', 'url' => $seoUrl('redirects.index'), 'keywords' => ['301', '410']],
            ['key' => 'not-found', 'label' => '404s', 'line' => 'Addresses visitors asked for that do not exist.', 'icon' => 'alert', 'url' => $seoUrl('not-found.index'), 'keywords' => ['missing', 'not found']],
        ]],
        ['label' => 'Setup', 'items' => [
            ['key' => 'strategy', 'label' => 'Strategy', 'line' => 'What the engine knows about the store.', 'icon' => 'pencil', 'url' => $seoUrl('strategy'), 'keywords' => ['keywords', 'voice']],
            ['key' => 'settings', 'label' => 'Engine settings', 'line' => 'Connections, rules and scheduling.', 'icon' => 'settings', 'url' => $seoUrl('settings'), 'keywords' => ['api', 'model', 'rules']],
        ]],
    ];
    $item = null;
    foreach ($groups as $g => $group) {
        foreach ($group['items'] as $i => $one) {
            if ($one['key'] === $active) {
                $groups[$g]['items'][$i]['current'] = true;
                $item = $one;
            }
        }
    }
    $vHeading = $heading ?? $item['label'] ?? $title;
    $vLine = $line ?? ($item['line'] ?? null);
    $vFramed = \App\Support\AdminFrame::embedded();
    $vFavicon = \App\Support\StoreIdentity::faviconUrl();
    $vSuccess = session('success');
    $vError = session('error');
    $vStyles = [
        'resources/css/admin/tailwind.css',
        'resources/css/admin/admin.css',
        'resources/js/admin/admin.js',
        'resources/js/app.js',
        'resources/css/pages/settings.css',
        'resources/css/pages/marketing.css',
    ];
@endphp
<x-layouts::admin :title="$title.': SEO'" :header="false" :framed="$vFramed" :styles="$vStyles">
    <x-slot:head>
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @if ($vFavicon)
            <link rel="icon" href="{{ $vFavicon }}">
        @endif
        @stack('head')
    </x-slot:head>

    @isset($savebar)
        <x-slot:savebar>{{ $savebar }}</x-slot:savebar>
    @endisset

    <x-ui.settings-shell title="SEO" :groups="$groups" :list-url="route('admin.extensions.seo.dashboard')"
        :heading="$vHeading" :line="$vLine">
        @isset($actions)
            <x-slot:actions>{{ $actions }}</x-slot:actions>
        @endisset
        @if (is_string($vError) && $vError !== '')
            <x-ui.banner state="bad" data-refusal><strong>{{ $vError }}</strong></x-ui.banner>
        @endif
        {{ $banners ?? '' }}
        {{ $slot }}
    </x-ui.settings-shell>

    @if (is_string($vSuccess) && $vSuccess !== '')
        <div hidden data-flash-toast="good">{{ $vSuccess }}</div>
    @endif

    <x-slot:foot>
        <p><a href="{{ route('home') }}" target="_blank" rel="noopener">View store</a></p>
        <p>VentaCart v{{ config('app.version') }}</p>
    </x-slot:foot>

    @push('admin-scripts')
        @unless ($vFramed)
            <div class="v-admin" x-data data-confirm-own>
                <x-admin.command-palette />
            </div>
        @endunless
        @if ($vFramed)
            <x-admin.frame-bridge :title="$title" />
        @endif
        @stack('scripts')
    @endpush
</x-layouts::admin>
