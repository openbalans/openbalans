@extends('openbalans::admin.frame')

@section('title', __('openbalans::admin.extension.title', ['name' => $extension->name]))
@section('width', 'ob-admin-main ob-admin-form')

@section('content')
    @php
        [$vendor, $name] = explode('/', $extension->package, 2);
        $hasChoice = $administrations !== [];
        $maker = $extension->author === null ? $extension->vendor : __('openbalans::admin.maker', ['author' => $extension->author, 'vendor' => $extension->vendor]);
    @endphp
    <a class="ob-admin-up" href="{{ route('admin') }}">
        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5"/><path d="M11 6l-6 6 6 6"/></svg>
        {{ __('openbalans::admin.extension.back') }}
    </a>
    <div class="ob-admin-head">
        <h1>{{ __('openbalans::admin.extension.title', ['name' => $extension->name]) }}</h1>
        <p>{{ $extension->description }} {{ __('openbalans::admin.extension.lead') }}</p>
    </div>

    @if ($refusal)
        <x-ob::alert :title="__('openbalans::admin.refusals.'.$refusal.'.title')" :meaning="__('openbalans::admin.refusals.'.$refusal.'.meaning')" :advice="__('openbalans::admin.refusals.'.$refusal.'.advice')" />
        @if ($refusal === 'needs_fresh_sign_in')
            <form method="post" action="{{ route('sign_out') }}" hx-nonce="{{ Vite::cspNonce() }}">
                <x-ob::button variant="outline" class="ob-btn-auto">{{ __('openbalans::admin.refusals.needs_fresh_sign_in.button') }}</x-ob::button>
            </form>
        @endif
    @endif

    @unless ($extension->isFromOpenbalans)
        <div class="ob-admin-warning">
            <svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l9.5 17h-19z"/><path d="M12 10v4M12 17.2v.1"/></svg>
            <div>
                <b>{{ __('openbalans::admin.extension.foreign') }}</b>
                <span>{{ __('openbalans::admin.extension.foreign_text', ['maker' => $maker]) }}</span>
                <small>{!! __('openbalans::admin.extension.package', ['package' => '<code>'.e($extension->package).'</code>', 'version' => e(preg_replace('/^v(?=\d)/', '', $extension->version))]) !!}</small>
            </div>
        </div>
    @endunless

    <div class="ob-admin-grants">
        <section class="ob-admin-may" aria-labelledby="may">
            <h2 id="may">{{ __('openbalans::admin.extension.may') }}</h2>
            <ul>
                @foreach ($extension->may as $capability)
                    <li>
                        <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
                        <span>
                            {{ __('openbalans::extensions.may.'.$capability) }}
                            @if (in_array($capability, $extension->newSinceApproval, true))
                                <span class="ob-admin-new">{{ __('openbalans::admin.extension.new') }}<span class="ob-sr-only"> {{ __('openbalans::admin.extension.new_hint') }}</span></span>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>
        </section>
        <section class="ob-admin-may-not" aria-labelledby="may-not">
            <h2 id="may-not">{{ __('openbalans::admin.extension.may_not') }}</h2>
            <ul>
                @foreach ($extension->mayNot as $capability)
                    <li>
                        <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                        <span>{{ __('openbalans::extensions.may_not.'.$capability) }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>

    <ob-activation>
        <form class="ob-admin-enable" method="post" action="{{ route('admin.extension.enable', ['vendor' => $vendor, 'name' => $name]) }}" hx-nonce="{{ Vite::cspNonce() }}">
            @foreach ($extension->may as $capability)
                <input type="hidden" name="capabilities[]" value="{{ $capability }}">
            @endforeach
            <fieldset class="ob-admin-for">
                <legend>{{ __('openbalans::admin.extension.for') }}</legend>
                <label class="ob-choice">
                    @if ($hasChoice)
                        <input type="radio" name="for" value="all" required{{ $for === 'all' ? ' checked' : '' }}>
                    @else
                        <input type="radio" name="for" value="all" checked>
                    @endif
                    <span><b>{{ __('openbalans::admin.extension.all') }}</b><small>{{ __('openbalans::admin.extension.all_hint') }}</small></span>
                </label>
                @if ($hasChoice)
                    <div class="ob-choice ob-choice-list">
                        <label>
                            <input type="radio" name="for" value="chosen" required{{ $for === 'chosen' ? ' checked' : '' }}>
                            <span><b>{{ __('openbalans::admin.extension.chosen') }}</b><small>{{ __('openbalans::admin.extension.chosen_hint') }}</small></span>
                        </label>
                        <fieldset class="ob-admin-chosen" data-chosen>
                            <legend class="ob-sr-only">{{ __('openbalans::admin.extension.chosen') }}</legend>
                            @foreach ($administrations as $administration)
                                <label><input type="checkbox" name="administrations[]" value="{{ $administration->administration }}" @checked(in_array($administration->administration, $chosen, true))>{{ $administration->name }}</label>
                            @endforeach
                        </fieldset>
                        <p class="ob-admin-ignored">{{ __('openbalans::admin.extension.all_ignored') }}</p>
                    </div>
                @else
                    <p>{{ __('openbalans::admin.extension.none') }}</p>
                @endif
            </fieldset>
            @unless ($extension->isFromOpenbalans)
                <label id="trust-label" class="ob-admin-trust"><input type="checkbox" id="trust" name="trusts_maker" value="1" required data-consent>{{ __('openbalans::admin.extension.trust') }}</label>
            @endunless
            <div class="ob-admin-actions">
                @if ($extension->isFromOpenbalans)
                    <button class="ob-btn ob-btn-primary ob-btn-auto">{{ __('openbalans::admin.extension.enable') }}</button>
                @else
                    <button class="ob-btn ob-btn-primary ob-btn-auto" data-needs-consent aria-describedby="trust-label">{{ __('openbalans::admin.extension.enable') }}</button>
                @endif
                <x-ob::button variant="outline" class="ob-btn-auto" :href="route('admin')">{{ __('openbalans::admin.extension.cancel') }}</x-ob::button>
            </div>
        </form>
    </ob-activation>
    <p class="ob-admin-note">{{ __('openbalans::admin.extension.footnote') }}</p>
@endsection
