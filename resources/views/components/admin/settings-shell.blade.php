@props([
    'title' => 'Settings',
    'active' => null,
    'landing' => false,
    'heading' => null,
    'line' => null,
    'back' => null,
    'styles' => [],
])
{{-- A settings page: the store's settings list (config/admin-settings-nav.php, filtered to what
     this user may open) beside the page's own content, in the UI kit's settings shell, inside
     the kit's admin layout.

     active: the list item this page belongs to. Its label and line are the pane's heading,
       unless the page gives its own heading and line.
     landing: true on the list's own page (/settings), which shows General's pane beside the
       list; on a phone it shows the list alone.
     back: [label, url] for a record inside a setting (one user, one template): the pane's header
       then opens with a link back to that setting's list, as a record page's header does, and on
       a phone that link takes the place of the shell's link back to the settings list.
     title: the document title, when it is not the heading.

     The admin's shared pieces come along as on every kit page: the command palette, the success
     flash handed to the kit's toasts, and the frame bridge when the page is framed. --}}
@php
    $vUser = auth()->guard('web')->user();
    $vItem = $active !== null ? \App\Support\SettingsNav::find($active) : null;
    $vHeading = $heading ?? $vItem['label'] ?? $title;
    $vBack = is_array($back) && count($back) === 2 ? array_values($back) : null;
    $vLine = $line ?? $vItem['line'] ?? null;
    $vGroups = \App\Support\SettingsNav::shellGroups($vUser, $active);
    $vDocTitle = ($title === 'Settings' && $vItem !== null && ! $landing) ? $vItem['label'] : $title;
    $vFramed = \App\Support\AdminFrame::embedded();
    $vFavicon = \App\Support\StoreIdentity::faviconUrl();
    $vSuccess = session('success');
    $vStyles = [
        ...\App\Support\AdminShell::frameEntries(),
        'resources/css/pages/settings.css',
        ...array_values((array) $styles),
    ];
@endphp
<x-layouts::admin :title="$landing ? 'Settings' : $vDocTitle.': Settings'" :header="false" :framed="$vFramed" :styles="$vStyles">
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

    <x-ui.settings-shell :groups="$vGroups" :list-url="route('admin.settings.index')" :landing="$landing"
        :heading="$vBack === null ? $vHeading : null" :line="$vBack === null ? $vLine : null" @class(['set-shell--record' => $vBack !== null])>
        @if ($vBack === null && isset($actions))
            <x-slot:actions>{{ $actions }}</x-slot:actions>
        @endif
        @if ($vBack !== null)
            {{-- The shell draws no header for a record; the record's own, with its back link. --}}
            <div class="phead">
                <div class="phead__body">
                    <a class="phead__back" href="{{ $vBack[1] }}"><x-ui.icon name="chevron-left" />{{ $vBack[0] }}</a>
                    <h1 class="phead__title">{{ $vHeading }}</h1>
                    @if (filled($vLine))<p class="phead__line">{{ $vLine }}</p>@endif
                </div>
                @isset($actions)
                    <div class="phead__acts">{{ $actions }}</div>
                @endisset
            </div>
            {{ $slot }}
        @else
            {{ $slot }}
        @endif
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
            <x-admin.frame-bridge :title="$vDocTitle" />
        @endif
        @stack('scripts')
    @endpush
</x-layouts::admin>
