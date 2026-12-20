{{-- The page around everything before signing in. --}}
@props(['title', 'slogan', 'host'])
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <title>{{ $title }} - Openbalans</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
</head>
<body>
    <div class="ob-gate">
        <header class="ob-gate-side">
            <x-ui::logo night-from="900px" />
            <p class="ob-gate-slogan">{{ $slogan }}</p>
            <p>{{ $host }}</p>
        </header>
        <main class="ob-gate-main">{{ $slot }}</main>
    </div>
</body>
</html>
