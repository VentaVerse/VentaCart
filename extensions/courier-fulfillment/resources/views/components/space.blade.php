{{-- Fulfillment's own settings: its pages (Settings, Status Mapping, Pickup Addresses) and its
     courier integrations listed beside the page, in the UI kit's settings shell, inside the
     kit's admin layout. The store's own courier list (Sales, Couriers) is not linked here; the
     queue's booking modal points at it where it matters.

     active: the list item this page belongs to.
     heading and line: the pane's title and the sentence under it; the item's own by default.
     back: [label, url] for a record inside a page (one pickup address): its header then opens
       with a link back to that page.
     title: the document title, when it is not the heading. --}}
@props(['title' => 'Fulfillment', 'active' => null, 'heading' => null, 'line' => null, 'back' => null])
@php
    $courierItems = [];
    foreach (\Extensions\CourierFulfillment\CourierManager::all() as $spaceCourier) {
        $courierItems[] = [
            'key' => $spaceCourier->getKey(),
            'label' => $spaceCourier->getName(),
            'line' => 'Account, booking defaults and status labels.',
            'icon' => 'truck',
            'url' => route('admin.fulfillment.settings.courier', $spaceCourier->getKey()),
        ];
    }
    $groups = [
        ['label' => 'Configuration', 'items' => [
            ['key' => 'settings', 'label' => 'Settings', 'line' => 'The queue, its statuses and COD.', 'icon' => 'settings', 'url' => route('admin.fulfillment.settings')],
            ['key' => 'status-mapping', 'label' => 'Status Mapping', 'line' => 'Which tab each order status sits in.', 'icon' => 'layers', 'url' => route('admin.fulfillment.settings.placement'), 'keywords' => ['placement', 'tabs', 'email']],
            ['key' => 'pickup-addresses', 'label' => 'Pickup Addresses', 'line' => 'Where couriers collect parcels.', 'icon' => 'pin', 'url' => route('admin.fulfillment.pickup-addresses.index')],
        ]],
        ['label' => 'Integrations', 'items' => $courierItems],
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
    $vLine = $line ?? ($back === null ? ($item['line'] ?? null) : null);
    $vBack = is_array($back) && count($back) === 2 ? array_values($back) : null;
    $vFramed = \App\Support\AdminFrame::embedded();
    $vFavicon = \App\Support\StoreIdentity::faviconUrl();
    $vSuccess = session('success');
    $vStyles = [
        'resources/css/admin/tailwind.css',
        'resources/css/admin/admin.css',
        'resources/js/admin/admin.js',
        'resources/js/app.js',
        'resources/css/pages/settings.css',
        'extensions/courier-fulfillment/resources/css/fulfillment.css',
    ];
@endphp
<x-layouts::admin :title="$title.': Fulfillment'" :header="false" :framed="$vFramed" :styles="$vStyles">
    <x-slot:head>
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @if ($vFavicon)
            <link rel="icon" href="{{ $vFavicon }}">
        @endif
        @stack('head')
    </x-slot:head>

    @isset($banners)
        <x-slot:banners>{{ $banners }}</x-slot:banners>
    @endisset
    @isset($savebar)
        <x-slot:savebar>{{ $savebar }}</x-slot:savebar>
    @endisset

    <x-ui.settings-shell title="Fulfillment" :groups="$groups" :list-url="route('admin.fulfillment.settings')"
        :heading="$vBack === null ? $vHeading : null" :line="$vBack === null ? $vLine : null" @class(['set-shell--record' => $vBack !== null])>
        @if ($vBack === null && isset($actions))
            <x-slot:actions>{{ $actions }}</x-slot:actions>
        @endif
        @if ($vBack !== null)
            <div class="phead">
                <div class="phead__body">
                    <a class="phead__back" href="{{ $vBack[1] }}"><x-ui.icon name="chevron-left" />{{ $vBack[0] }}</a>
                    <h1 class="phead__title">{{ $vHeading }}</h1>
                    @if (filled($line))<p class="phead__line">{{ $line }}</p>@endif
                </div>
                @isset($actions)
                    <div class="phead__acts">{{ $actions }}</div>
                @endisset
            </div>
        @endif
        @if (is_string(session('error')) && session('error') !== '')
            <x-ui.banner state="bad" data-refusal><strong>{{ session('error') }}</strong></x-ui.banner>
        @endif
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
