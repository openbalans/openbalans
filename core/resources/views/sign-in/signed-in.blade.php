{{-- Plain HTML until the first screen after signing in has an approved design (DS-0). --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('openbalans::assets')
    <title>Openbalans</title>
</head>
<body>
    <main>
        <h1>{{ __('openbalans::sign-in.signed_in') }}</h1>
        @if ($administrations === [])
            <p>{{ __('openbalans::sign-in.no_administrations') }}</p>
        @else
            <h2>{{ __('openbalans::sign-in.administrations') }}</h2>
            <ul>
                @foreach ($administrations as $administration)
                    <li><a href="{{ route('entries', ['administration' => $administration->administration]) }}">{{ $administration->name }}</a></li>
                @endforeach
            </ul>
        @endif
        <form method="post" action="{{ route('sign_out') }}" hx-nonce="{{ Vite::cspNonce() }}">
            <button>{{ __('openbalans::sign-in.sign_out') }}</button>
        </form>
    </main>
</body>
</html>
