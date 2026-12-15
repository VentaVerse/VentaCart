{{--
    The store closed for maintenance. Core gives the words ($heading,
    $message) so every theme says the same; the page carries only the
    store's logo, since every other link would lead back here.
--}}
@php
    $vSiteName = \App\Support\StoreIdentity::name();
    $vAccent = method_exists(\App\Support\StoreIdentity::class, 'accentColor') ? \App\Support\StoreIdentity::accentColor() : '#2f55e4';
    $vTheme = app(\App\Services\ThemeService::class)->getActiveTheme();
    $vEmail = \App\Support\StoreIdentity::email();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" style="--accent: {{ $vAccent }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $heading }} - {{ $vSiteName }}</title>
    @if ($vFavicon = \App\Support\StoreIdentity::faviconUrl())
        <link rel="icon" href="{{ $vFavicon }}">
    @endif
    @vite(['resources/themes/' . $vTheme . '/css/theme.css'])
</head>
<body class="page-maintenance">
    @include('partials.icons')
    <main class="closed">
        <div class="closed-card">
            <span class="logo closed-logo">
                @if ($vLogo = \App\Support\StoreIdentity::logoUrl())
                    <img src="{{ $vLogo }}" alt="{{ $vSiteName }}">
                @else
                    <span class="logo-mark" aria-hidden="true">{{ \App\Support\StoreIdentity::initial() }}</span>
                    <span class="logo-name">{{ $vSiteName }}</span>
                @endif
            </span>
            <span class="empty-ic"><svg class="i" aria-hidden="true"><use href="#i-clock"/></svg></span>
            <h1>{{ $heading }}</h1>
            <p>{{ $message }}</p>
            @if ($vEmail)
                <a class="btn btn-ghost" href="mailto:{{ $vEmail }}"><svg class="i" aria-hidden="true"><use href="#i-mail"/></svg> {{ $vEmail }}</a>
            @endif
        </div>
    </main>
</body>
</html>
