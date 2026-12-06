{{-- The SEO pages, listed beside the page in the UI kit's settings shell, inside the kit's admin
     layout: the work (overview, review queue, slugs), each kind of content's meta, the traffic
     pages (Search Console, redirects, 404s) and the setup (strategy and the engine settings).

     active: the list item this page belongs to.
     heading: the pane's title, the item's label by default; line: a sentence under it.
     title: the document title, when it is not the heading. --}}
@props(['title' => 'SEO', 'active' => null, 'heading' => null, 'line' => null])
@php
    $seoUrl = fn (string $name, array $params = []) => route('admin.extensions.seo.'.$name, $params);
    $groups = [
        ['label' => 'Work', 'items' => [
            ['key' => 'dashboard', 'label' => 'Overview', 'icon' => 'dashboard', 'url' => $seoUrl('dashboard'), 'keywords' => ['dashboard', 'health']],
            ['key' => 'review', 'label' => 'Review queue', 'icon' => 'check-circle', 'url' => $seoUrl('review'), 'keywords' => ['suggestions', 'accept']],
            ['key' => 'slugs', 'label' => 'Slugs', 'icon' => 'link', 'url' => $seoUrl('slugs'), 'keywords' => ['url', 'address']],
        ]],
        ['label' => 'Content', 'items' => [
            ['key' => 'products', 'label' => 'Products', 'icon' => 'box', 'url' => $seoUrl('entities', ['type' => 'products'])],
            ['key' => 'categories', 'label' => 'Categories', 'icon' => 'folder', 'url' => $seoUrl('entities', ['type' => 'categories'])],
            ['key' => 'brands', 'label' => 'Brands', 'icon' => 'layers', 'url' => $seoUrl('entities', ['type' => 'brands'])],
            ['key' => 'blog', 'label' => 'Blog', 'icon' => 'file', 'url' => $seoUrl('entities', ['type' => 'blog'])],
            ['key' => 'pages', 'label' => 'Pages', 'icon' => 'file', 'url' => $seoUrl('entities', ['type' => 'pages']), 'keywords' => ['home page']],
        ]],
        ['label' => 'Traffic', 'items' => [
            ['key' => 'search-console', 'label' => 'Search Console', 'icon' => 'search', 'url' => $seoUrl('search-console'), 'keywords' => ['google', 'queries']],
            ['key' => 'redirects', 'label' => 'Redirects', 'icon' => 'arrow-up', 'url' => $seoUrl('redirects.index'), 'keywords' => ['301', '410']],
            ['key' => 'not-found', 'label' => '404s', 'icon' => 'alert', 'url' => $seoUrl('not-found.index'), 'keywords' => ['missing', 'not found']],
        ]],
        ['label' => 'Setup', 'items' => [
            ['key' => 'strategy', 'label' => 'Strategy', 'icon' => 'pencil', 'url' => $seoUrl('strategy'), 'keywords' => ['keywords', 'voice']],
            ['key' => 'settings', 'label' => 'Engine settings', 'icon' => 'settings', 'url' => $seoUrl('settings'), 'keywords' => ['api', 'model', 'rules']],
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
    $vFramed = \App\Support\AdminFrame::embedded();
    $vFavicon = \App\Support\StoreIdentity::adminFaviconUrl();
    $vSuccess = session('success');
    $vError = session('error');
    $vStyles = [
        ...\App\Support\AdminShell::frameEntries(),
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


    <x-ui.settings-shell title="SEO" :groups="$groups" :list-url="route('admin.extensions.seo.dashboard')"
        :heading="$vHeading" :line="$line">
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
            <x-admin.command-palette />
        @endunless
        @if ($vFramed)
            <x-admin.frame-bridge :title="$title" />
        @endif
        @stack('scripts')
    @endpush
</x-layouts::admin>
