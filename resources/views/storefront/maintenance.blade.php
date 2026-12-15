{{-- Core's plain maintenance page, for a theme that has no maintenance view of its own. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $heading }} - {{ $siteName }}</title>
    @vite('resources/css/storefront/no-theme.css')
</head>
<body class="no-theme">
    <main class="no-theme__card">
        <h1>{{ $heading }}</h1>
        <p>{{ $message }}</p>
    </main>
</body>
</html>
