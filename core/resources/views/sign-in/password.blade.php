<x-ob::gate :title="__('openbalans::sign-in.title')" :slogan="__('openbalans::sign-in.slogan')" :host="$host">
    <ob-steps>
        <form method="post" action="{{ route('sign_in.password') }}" hx-post="{{ route('sign_in.password') }}" hx-target="#code-step" hx-swap="innerHTML" hx-sync="this:drop" hx-nonce="{{ Vite::cspNonce() }}">
            <fieldset data-step>
                <div class="ob-gate-step">
                    <h1>{{ __('openbalans::sign-in.password_title') }}</h1>
                    <p>{{ __('openbalans::sign-in.password_intro') }}</p>
                    <x-ob::field name="email" type="email" autocomplete="username" required maxlength="254" :label="__('openbalans::sign-in.email')" />
                    <x-ob::field name="password" type="password" autocomplete="current-password" required :label="__('openbalans::sign-in.password')" />
                    <div class="ob-gate-actions">
                        <x-ob::button>{{ __('openbalans::sign-in.continue') }}</x-ob::button>
                        @if ($allowsPasskeys)
                            <x-ob::button variant="outline" :href="route('sign_in')">{{ __('openbalans::sign-in.back_to_passkey') }}</x-ob::button>
                        @endif
                    </div>
                </div>
            </fieldset>
            <fieldset data-step hidden disabled>
                <div class="ob-gate-step">
                    <h1>{{ __('openbalans::sign-in.code_title') }}</h1>
                    <p>{{ __('openbalans::sign-in.code_intro') }}</p>
                    <div id="code-step" class="ob-gate-result">
                        @include('openbalans::sign-in.code', ['hasFailed' => false, 'minutes' => null])
                    </div>
                    <div class="ob-gate-actions">
                        <x-ob::button>{{ __('openbalans::sign-in.sign_in') }}</x-ob::button>
                        <x-ob::button variant="outline" type="button" data-back>{{ __('openbalans::sign-in.back_to_password') }}</x-ob::button>
                    </div>
                </div>
            </fieldset>
        </form>
    </ob-steps>
</x-ob::gate>
