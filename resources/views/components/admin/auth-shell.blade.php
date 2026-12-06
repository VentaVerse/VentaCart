@props(['title' => 'Sign in'])
{{-- The admin sign-in pages (sign in, forgot and reset password, confirm
     password, first account): the UI kit's auth pattern, one panel on the
     canvas with the theme switch above it. Whoever reaches these pages is
     signing in to a store, so the logo sits above the panel, with the
     store's saved name under it when one is set. A blank name shows nothing
     rather than the application name, which the default logo already says.
     It shows no menu and no user data. --}}
@php
    $vShell = \App\Support\AdminShell::props(null);
    $vStoreName = (string) $vShell['brand'];
    $vLogo = $vShell['logo'];
    $vSavedName = \App\Support\StoreIdentity::savedName();
    $vFavicon = \App\Support\StoreIdentity::adminFaviconUrl();
    $vStatus = session('status');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $vShell['theme'] === 'dark' ? 'dark' : 'light' }}">
<head>
    <x-layouts::admin.head :title="$title . ': ' . $vStoreName" :theme="$vShell['theme']" :theme-key="$vShell['themeKey']" />
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if ($vFavicon)
        <link rel="icon" href="{{ $vFavicon }}">
    @endif
    @stack('head')
</head>
<body class="auth">
<a class="skip" href="#content">Skip to content</a>
<div class="auth__theme"><x-layouts::admin.theme-switch :theme="$vShell['theme']" /></div>
<main class="auth__main" id="content" tabindex="-1">
    <div class="auth__brand">
        @if (filled($vLogo))
            <img class="auth__logo" src="{{ $vLogo }}" alt="{{ $vStoreName }}">
        @endif
        @if (filled($vSavedName))
            <span class="auth__name">{{ $vSavedName }}</span>
        @endif
    </div>
    <div class="auth__panel">
        <h1 class="auth__title">{{ $title }}</h1>
        @if (is_string($vStatus) && $vStatus !== '')
            <x-ui.banner state="good" class="auth__status">{{ $vStatus }}</x-ui.banner>
        @endif

        {{ $slot }}
    </div>
</main>
@stack('scripts')
</body>
</html>
