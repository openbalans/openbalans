{{-- Plain HTML until the first screen after signing in has an approved design (DS-0). --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <title>Openbalans</title>
</head>
<body>
    <main>
        <h1>{{ __('platform::sign-in.signed_in') }}</h1>
        <form method="post" action="{{ route('sign_out') }}" hx-nonce="{{ Vite::cspNonce() }}">
            <button>{{ __('platform::sign-in.sign_out') }}</button>
        </form>
    </main>
</body>
</html>
