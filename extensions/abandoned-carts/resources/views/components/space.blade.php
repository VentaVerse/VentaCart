{{-- Abandoned carts' pages, listed beside the page in the UI kit's settings shell, inside the kit's
     admin layout: the work (the carts, the reminders sent, the carts that came back as orders)
     and the setup (the rules, the email templates and the settings).

     active: the list item this page belongs to.
     heading and line: the pane's title and the sentence under it; the item's own by default.
     back: [label, url] for a record inside a page (one cart, rule or template): its header then
       opens with a link back to that page.
     title: the document title, when it is not the heading. --}}
@props(['title' => 'Abandoned carts', 'active' => null, 'heading' => null, 'line' => null, 'back' => null])
@php
    $groups = [
        ['label' => 'Work', 'items' => [
            ['key' => 'carts', 'label' => 'Carts', 'line' => 'Carts left with items in them.', 'icon' => 'cart', 'url' => route('admin.abandoned-carts.index')],
            ['key' => 'notifications', 'label' => 'Notifications', 'line' => 'The reminder emails each cart was sent.', 'icon' => 'inbox', 'url' => route('admin.abandoned-carts.notifications'), 'keywords' => ['notifications', 'emails']],
            ['key' => 'recovered', 'label' => 'Recovered', 'line' => 'Carts that came back as orders.', 'icon' => 'check-circle', 'url' => route('admin.abandoned-carts.recovered')],
        ]],
        ['label' => 'Setup', 'items' => [
            ['key' => 'rules', 'label' => 'Rules', 'line' => 'Which email a quiet cart gets, and when.', 'icon' => 'layers', 'url' => route('admin.abandoned-carts.rules')],
            ['key' => 'templates', 'label' => 'Templates', 'line' => 'The reminder emails.', 'icon' => 'file', 'url' => route('admin.abandoned-carts.templates'), 'keywords' => ['email']],
            ['key' => 'settings', 'label' => 'Settings', 'line' => 'Whether reminders go out, and scheduling.', 'icon' => 'settings', 'url' => route('admin.abandoned-carts.settings')],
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
    $vLine = $line ?? ($back === null ? ($item['line'] ?? null) : null);
    $vBack = is_array($back) && count($back) === 2 ? array_values($back) : null;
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
<x-layouts::admin :title="$title.': Abandoned carts'" :header="false" :framed="$vFramed" :styles="$vStyles">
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

    <x-ui.settings-shell title="Abandoned carts" :groups="$groups" :list-url="route('admin.abandoned-carts.index')"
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
