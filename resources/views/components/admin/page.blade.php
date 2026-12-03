@props(['title' => 'Admin', 'header' => true, 'line' => null, 'trail' => [], 'stamp' => null, 'styles' => []])
{{-- An admin page drawn with the UI kit's own parts, inside the kit's admin layout. The layout
     draws the page header (title, line and the actions slot) and the content sits straight in
     the kit's content region, so only the kit's styles and the page's own apply to it. header
     false draws no page header, for a page that draws its own (the media library, whose view
     is shared with another app); the title then only names the document. The banners slot goes
     under the page header; trail (the page's ancestors, each [label, url]), stamp (a record's
     ids and dates) and the savebar slot go to the layout as they are; styles are the page's own
     further Vite entries.

     The admin's shared pieces that predate the kit still come along: the command palette (the
     header search opens it), the success flash handed to the kit's toasts, the frame bridge when
     the page is shown inside another admin page, and the foot under the menu. The palette is an
     Alpine component styled by the older admin stylesheet, so those bundles load too, and it sits
     in its own .v-admin wrapper at the end of the body. Confirms on the page are the kit's own
     (data-confirm). --}}
@php
    $vFramed = \App\Support\AdminFrame::embedded();
    $vFavicon = \App\Support\StoreIdentity::faviconUrl();
    $vSuccess = session('success');
    $vStyles = [
        'resources/css/admin/tailwind.css',
        'resources/css/admin/admin.css',
        'resources/js/admin/admin.js',
        'resources/js/app.js',
        ...array_values((array) $styles),
    ];
@endphp
<x-layouts::admin :title="$title" :header="$header" :line="$line" :trail="$trail" :stamp="$stamp" :framed="$vFramed" :styles="$vStyles">
    <x-slot:head>
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @if ($vFavicon)
            <link rel="icon" href="{{ $vFavicon }}">
        @endif
        @stack('head')
    </x-slot:head>

    @isset($actions)
        <x-slot:actions>{{ $actions }}</x-slot:actions>
    @endisset
    @isset($banners)
        <x-slot:banners>{{ $banners }}</x-slot:banners>
    @endisset
    @isset($savebar)
        <x-slot:savebar>{{ $savebar }}</x-slot:savebar>
    @endisset

    {{ $slot }}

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
