{{-- The frame around every admin page: calmer than the books themselves (DS-0, approved 22 December 2026). --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('openbalans::assets')
    <title>@yield('title') - {{ __('openbalans::admin.title') }} - Openbalans</title>
    <link rel="icon" href="{{ asset('vendor/openbalans/images/favicon.svg') }}" type="image/svg+xml">
</head>
<body>
    <div class="ob-admin">
        <header class="ob-admin-top">
            <div class="ob-lockup ob-lockup-night">
                <img src="{{ asset('vendor/openbalans/images/openbalans-mark-wit.svg') }}" alt="" width="44" height="30">
                <span><b>open</b>balans</span>
            </div>
            <span class="ob-admin-label">{{ __('openbalans::admin.label') }}</span>
            <a class="ob-admin-back" href="{{ route('home') }}">
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5"/><path d="M11 6l-6 6 6 6"/></svg>
                {{ __('openbalans::admin.back') }}
            </a>
            <button type="button" class="ob-admin-account" popovertarget="ob-account-menu" aria-label="{{ __('openbalans::admin.account') }}">
                <span class="ob-admin-avatar" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg></span>
                <span class="ob-admin-name">{{ __('openbalans::admin.account_short') }}</span>
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"/></svg>
            </button>
            <div id="ob-account-menu" class="ob-admin-menu" popover>
                <a class="ob-admin-menu-back" href="{{ route('home') }}">{{ __('openbalans::admin.back') }}</a>
                <form method="post" action="{{ route('sign_out') }}" hx-nonce="{{ Vite::cspNonce() }}">
                    <button>{{ __('openbalans::admin.sign_out') }}</button>
                </form>
            </div>
        </header>
        <div class="ob-admin-body">
            <nav class="ob-admin-side" aria-label="{{ __('openbalans::admin.nav') }}">
                <a {!! request()->routeIs('admin') ? 'aria-current="page"' : 'class="ob-admin-parent"' !!} href="{{ route('admin') }}">{{ __('openbalans::admin.nav_overview') }}</a>
            </nav>
            <main class="@yield('width', 'ob-admin-main')">
                @yield('content')
            </main>
        </div>
        <nav class="ob-admin-bottom" aria-label="{{ __('openbalans::admin.nav') }}">
            <a {!! request()->routeIs('admin') ? 'aria-current="page"' : 'class="ob-admin-parent"' !!} href="{{ route('admin') }}">
                <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 11l8-7 8 7v9H4z"/></svg>
                {{ __('openbalans::admin.nav_overview') }}
            </a>
        </nav>
    </div>
</body>
</html>
