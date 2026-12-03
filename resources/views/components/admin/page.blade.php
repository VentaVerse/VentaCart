@props(['title' => 'Admin', 'header' => true, 'line' => null, 'trail' => [], 'stamp' => null, 'styles' => []])
{{-- An admin page drawn with the UI kit's own parts, inside the kit's admin layout. The layout
     draws the page header (title, line and the actions slot) and the content sits straight in
     the kit's content region, so only the kit's styles and the page's own apply to it. header
     false draws no page header, for a page that draws its own (the media library, whose view
     is shared with another app); the title then only names the document. The banners slot goes
     under the page header; trail (the page's ancestors, each [label, url]), stamp (a record's
     ids and dates) and the savebar slot go to the layout as they are; styles are the page's own
     further Vite entries.

     The app's own pieces come along (AdminShell::frameEntries()): the command palette (the
     header search opens it), the success flash handed to the kit's toasts, the frame bridge when
     the page is shown inside another admin page, and the foot under the menu. Confirms on the
     page are the kit's own (data-confirm). --}}
@php
    $vFramed = \App\Support\AdminFrame::embedded();
    $vFavicon = \App\Support\StoreIdentity::faviconUrl();
    $vSuccess = session('success');
    $vStyles = [
        ...\App\Support\AdminShell::frameEntries(),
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
            <x-admin.command-palette />
        @endunless
        @if ($vFramed)
            <x-admin.frame-bridge :title="$title" />
        @endif
        @stack('scripts')
    @endpush
</x-layouts::admin>
