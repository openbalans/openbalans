{{-- Giving the client of an agent access (ADR-0021). The name is what the client claims; the host of its address is what the person checks. --}}
@if ($isBroken)
    <x-ob::gate :title="__('openbalans::oauth.broken.title')" :slogan="__('openbalans::sign-in.slogan')" :host="$appHost">
        <div class="ob-gate-step ob-consent">
            <h1>{{ __('openbalans::oauth.broken.title') }}</h1>
            @if ($back === null)
                <x-ob::alert :title="__('openbalans::oauth.broken.alert')" :meaning="__('openbalans::oauth.broken.meaning')" :advice="__('openbalans::oauth.broken.advice')" />
            @else
                <x-ob::alert :title="__('openbalans::oauth.broken.request_alert')" :meaning="__('openbalans::oauth.broken.request_meaning')" :advice="__('openbalans::oauth.broken.request_advice')" />
            @endif
            <div class="ob-gate-actions">
                <x-ob::button variant="outline" :href="route('home')">{{ __('openbalans::oauth.broken.home') }}</x-ob::button>
            </div>
            @if ($back !== null)
                {{-- A plain link: the person decides to go there, the page never sends anybody. --}}
                <p class="ob-consent-later"><a href="{{ $back }}" rel="noreferrer">{{ __('openbalans::oauth.broken.back', ['host' => $backHost]) }}</a></p>
            @endif
        </div>
    </x-ob::gate>
@else
    @php($title = $error === null ? __('openbalans::oauth.title') : __('openbalans::oauth.error_title', ['title' => __('openbalans::oauth.title')]))
    @php($errorText = $error === null ? null : __("openbalans::oauth.errors.{$error}"))
    <x-ob::gate :title="$title" :slogan="__('openbalans::sign-in.slogan')" :host="$appHost">
        <form method="post" action="{{ route('oauth.authorize') }}" hx-nonce="{{ Vite::cspNonce() }}" class="ob-consent-form">
            @foreach ($fields as $field => $value)
                <input type="hidden" name="{{ $field }}" value="{{ $value }}">
            @endforeach
            <div class="ob-gate-step ob-consent">
                <h1>{{ __('openbalans::oauth.title') }}</h1>
                @if ($errorIn === 'form')
                    <p class="ob-consent-error" id="consent-error" role="alert" tabindex="-1" autofocus>{{ $errorText }}</p>
                @endif
                <section class="ob-consent-client" aria-label="{{ __('openbalans::oauth.who') }}">
                    @if ($name === '')
                        <p>{{ __('openbalans::oauth.claims_unnamed') }}</p>
                    @else
                        <p>{!! __('openbalans::oauth.claims', ['name' => '<b>'.e(Str::limit($name, 60)).'</b>']) !!}</p>
                    @endif
                    <small>{{ __('openbalans::oauth.returns_to') }}</small>
                    <span class="ob-consent-host">{{ $host }}</span>
                    <p class="ob-hint">{{ __($isOwnComputer ? 'openbalans::oauth.hint_own_computer' : 'openbalans::oauth.hint_elsewhere') }} {{ __('openbalans::oauth.hint_check') }}</p>
                    <p class="ob-hint">{{ __('openbalans::oauth.through', ['extension' => $extension]) }}</p>
                </section>
                <fieldset class="ob-admin-for" aria-describedby="choose-hint{{ $errorIn === 'administrations' ? ' consent-error' : '' }}">
                    <legend>{{ __('openbalans::oauth.administrations') }}</legend>
                    @if ($errorIn === 'administrations')
                        <p class="ob-consent-error" id="consent-error" role="alert" tabindex="-1" autofocus>{{ $errorText }}</p>
                    @endif
                    @if ($administrations === [])
                        <p id="choose-hint">{{ __('openbalans::oauth.no_administrations') }}</p>
                    @else
                        <p id="choose-hint">{{ __('openbalans::oauth.choose_one') }}</p>
                        @foreach ($administrations as $books)
                            <label class="ob-choice">
                                <input type="checkbox" name="administrations[]" value="{{ $books['id'] }}" @checked($books['isChecked']) @if ($books['isOwner']) data-owned @endif>
                                <span><b>{{ $books['name'] }}</b><small>{{ __('openbalans::oauth.roles.'.$books['role']) }}</small></span>
                                @unless ($books['isOwner'])
                                    <span class="ob-consent-readonly">{{ __('openbalans::oauth.read_only') }}</span>
                                @endunless
                            </label>
                        @endforeach
                    @endif
                </fieldset>
                <fieldset class="ob-admin-for" @if ($errorIn === 'scope') aria-describedby="consent-error" @endif>
                    <legend>{{ __('openbalans::oauth.scope') }}</legend>
                    @if ($errorIn === 'scope')
                        <p class="ob-consent-error" id="consent-error" role="alert" tabindex="-1" autofocus>{{ $errorText }}</p>
                    @endif
                    <label class="ob-choice">
                        <input type="radio" name="scope" value="read" @checked(! $propose)>
                        <span><b>{{ __('openbalans::oauth.read') }}</b><small>{{ __('openbalans::oauth.read_hint') }}</small></span>
                    </label>
                    @if (in_array(true, array_column($administrations, 'isOwner'), true))
                        <label class="ob-choice ob-consent-propose">
                            <input type="radio" name="scope" value="propose" @checked($propose)>
                            <span><b>{{ __('openbalans::oauth.propose') }}</b><small>{{ __('openbalans::oauth.propose_hint') }}</small><span class="ob-consent-tag">{{ __('openbalans::oauth.propose_tag') }}</span></span>
                        </label>
                    @endif
                    <p class="ob-consent-why">{{ __('openbalans::oauth.why') }}</p>
                </fieldset>
                <section class="ob-admin-grants">
                    <section class="ob-admin-may-not" aria-labelledby="may-not">
                        <h2 id="may-not">{{ __('openbalans::oauth.never') }}</h2>
                        <ul>
                            @foreach (['never_post', 'never_others'] as $never)
                                <li>
                                    <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                                    <span>{{ __('openbalans::oauth.'.$never) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                </section>
                <div class="ob-gate-actions">
                    @if ($administrations !== [])
                        <x-ob::button name="decision" value="allow">{{ __('openbalans::oauth.allow') }}</x-ob::button>
                    @endif
                    <x-ob::button variant="outline" name="decision" value="deny">{{ __('openbalans::oauth.deny') }}</x-ob::button>
                </div>
                <p class="ob-consent-later">{{ __('openbalans::oauth.later') }}</p>
            </div>
        </form>
    </x-ob::gate>
@endif
