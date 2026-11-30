@props(['title' => 'Admin'])
{{-- Every admin page that predates the UI kit renders through here, inside
     the kit's admin layout: its sidebar, header, account menu, theme switch,
     phone drawer, toasts and confirm. The layout's app props (menu, brand,
     account links, theme) come from AdminShell through the layout's view
     composer.

     The page's own content keeps the stylesheets and scripts it was written
     for: they load as the layout's further entries, and the content sits in
     a .v-admin wrapper that scopes them. Such a page draws its own head
     (title, trail, actions), so the layout draws none (header false) and
     the title only names the document. A page's @push('head') and
     @push('scripts') land in the layout's head and at the end of the body.
     Its own confirms are Alpine dialogs, so the kit's confirm leaves the
     wrapper alone (data-confirm-own).

     Rendered inside another admin page (the layout editor's panel), the
     page is framed: the kit drops its nav and header, and the frame bridge
     tells the framing page what it is showing. --}}
@php
    $vFramed = \App\Support\AdminFrame::embedded();
    $vStoreName = \App\Support\StoreIdentity::name();
    $vFavicon = \App\Support\StoreIdentity::faviconUrl();
    // The older pages flash 'success'; the kit's toasts read 'status',
    // 'warning' and 'error'. The admin script hands this one to the kit.
    $vSuccess = session('success');
@endphp
<x-layouts::admin
    :title="$title . ': ' . $vStoreName"
    :framed="$vFramed"
    :header="false"
    :styles="['resources/css/admin/tailwind.css', 'resources/css/admin/admin.css', 'resources/js/admin/admin.js', 'resources/js/app.js']"
>
    <x-slot:head>
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @if ($vFavicon)
            <link rel="icon" href="{{ $vFavicon }}">
        @endif
        @stack('head')
    </x-slot:head>

    {{-- x-data: the older pages bind Alpine (@click, :class) on elements
         that sit in no component of their own, so the wrapper is their
         Alpine root, as the old layout's body was. --}}
    <div class="v-admin" x-data data-confirm-own>
        {{ $slot }}
        @unless ($vFramed)
            <x-admin.command-palette />
        @endunless
    </div>
    @if (is_string($vSuccess) && $vSuccess !== '')
        <div hidden data-flash-toast="good">{{ $vSuccess }}</div>
    @endif

    <x-slot:foot>
        <p><a href="{{ route('home') }}" target="_blank" rel="noopener">View store</a></p>
        <p>VentaCart v{{ config('app.version') }}</p>
    </x-slot:foot>

    @push('admin-scripts')
        @if ($vFramed)
            <x-admin.frame-bridge :title="$title" />
        @endif
        @stack('scripts')
    @endpush
</x-layouts::admin>
