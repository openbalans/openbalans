{{-- The entries beside one entry on a large screen, one or the other on a phone (DS-0, approved 28 December 2026). --}}
@php($listUrl = route('entries', array_filter(['administration' => $books->administration, 'after' => $after])))
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('openbalans::assets')
    {{-- What just happened comes first, so a screen reader says it when the page opens (U15). --}}
    <title>{{ $done ? $done.' - ' : '' }}{{ $view ? $view->entry->description.' - ' : '' }}{{ __('openbalans::entries.title') }} - {{ $books->name }} - Openbalans</title>
    <link rel="icon" href="{{ asset('vendor/openbalans/images/favicon.svg') }}" type="image/svg+xml">
</head>
<body>
    @if ($view)
        <a class="ob-skip" href="#entry">{{ __('openbalans::entries.skip') }}</a>
    @endif
    <div @class(['ob-books', 'ob-books-open' => $view])>
        <header class="ob-books-top">
            @if ($view)
                <a class="ob-books-back" href="{{ $listUrl }}">
                    <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5"/><path d="M11 6l-6 6 6 6"/></svg>
                    {{ __('openbalans::entries.back') }}
                </a>
            @else
                <div class="ob-lockup ob-lockup-night">
                    <img src="{{ asset('vendor/openbalans/images/openbalans-mark-wit.svg') }}" alt="" width="38" height="26">
                    <span><b>open</b>balans</span>
                </div>
            @endif
            <button type="button" class="ob-books-account" popovertarget="ob-books-menu" aria-label="{{ __('openbalans::entries.account') }}">
                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
            </button>
        </header>
        <div id="ob-books-menu" class="ob-books-menu" popover>
            <p>{{ $books->name }}</p>
            <a href="{{ route('home') }}">{{ __('openbalans::entries.all_administrations') }}</a>
            <form method="post" action="{{ route('sign_out') }}" hx-nonce="{{ Vite::cspNonce() }}">
                <button>{{ __('openbalans::entries.sign_out') }}</button>
            </form>
        </div>

        <nav class="ob-books-side" aria-label="{{ __('openbalans::entries.nav') }}">
            <div class="ob-lockup ob-lockup-night">
                <img src="{{ asset('vendor/openbalans/images/openbalans-mark-wit.svg') }}" alt="" width="44" height="30">
                <span><b>open</b>balans</span>
            </div>
            <a href="{{ route('entries', ['administration' => $books->administration]) }}" aria-current="page">{{ __('openbalans::entries.title') }}</a>
            <div class="ob-books-side-end">
                <a href="{{ route('home') }}">{{ __('openbalans::entries.all_administrations') }}</a>
                <form method="post" action="{{ route('sign_out') }}" hx-nonce="{{ Vite::cspNonce() }}">
                    <button>{{ __('openbalans::entries.sign_out') }}</button>
                </form>
            </div>
        </nav>

        <main class="ob-books-main">
            @include('openbalans::entries.list')
            @if ($view)
                @include('openbalans::entries.detail')
            @endif
        </main>
    </div>
</body>
</html>
