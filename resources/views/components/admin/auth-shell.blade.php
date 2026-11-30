@props(['title' => 'Sign in', 'subtitle' => null])
{{-- The admin sign-in pages (sign in, forgot and reset password, confirm
     password, first account): the UI kit's auth pattern, one panel on the
     canvas with the theme switch above it. Whoever reaches these pages is
     signing in to a store, so the store's logo, or its mark and name, sits
     above the panel. It shows no menu and no user data. --}}
@php
    $vShell = \App\Support\AdminShell::props(null);
    $vStoreName = (string) $vShell['brand'];
    $vLogo = $vShell['logo'];
    $vFavicon = \App\Support\StoreIdentity::faviconUrl();
    $vStatus = session('status');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $vShell['theme'] === 'dark' ? 'dark' : 'light' }}">
<head>
    <x-layouts::admin.head :title="$title . ': ' . $vStoreName" :theme="$vShell['theme']" :theme-key="$vShell['themeKey']" :styles="['resources/css/admin/auth.css']" />
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if ($vFavicon)
        <link rel="icon" href="{{ $vFavicon }}">
    @endif
    @stack('head')
</head>
<body class="auth">
<div class="auth__theme"><x-layouts::admin.theme-switch :theme="$vShell['theme']" /></div>
<main class="auth__main" id="content">
    <div class="auth-column">
        <a class="auth-store" href="{{ route('login') }}">
            @if (filled($vLogo))
                <img class="auth-store__logo" src="{{ $vLogo }}" alt="{{ $vStoreName }}">
            @else
                <span class="auth-store__mark" aria-hidden="true">{{ mb_strtoupper(mb_substr($vStoreName, 0, 1)) }}</span>
                <span class="auth-store__name">{{ $vStoreName }}</span>
            @endif
        </a>
        <div class="auth__panel">
            <h1 class="auth__title">{{ $title }}</h1>
            @if ($subtitle)
                <p class="auth__line">{{ $subtitle }}</p>
            @endif
            @if (is_string($vStatus) && $vStatus !== '')
                <x-ui.banner state="good" class="auth__status">{{ $vStatus }}</x-ui.banner>
            @endif

            {{ $slot }}
        </div>
    </div>
</main>
@stack('scripts')
</body>
</html>
