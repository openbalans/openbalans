<x-ui::gate :title="__('platform::sign-in.title')" :slogan="__('platform::sign-in.slogan')" :host="$host">
    <ob-steps>
        <form method="post" action="{{ route('sign_in.password') }}" hx-post="{{ route('sign_in.password') }}" hx-target="#code-step" hx-swap="innerHTML" hx-sync="this:drop" hx-nonce="{{ Vite::cspNonce() }}">
            <fieldset data-step>
                <div class="ob-gate-step">
                    <h1>{{ __('platform::sign-in.password_title') }}</h1>
                    <p>{{ __('platform::sign-in.password_intro') }}</p>
                    <x-ui::field name="email" type="email" autocomplete="username" required maxlength="254" :label="__('platform::sign-in.email')" />
                    <x-ui::field name="password" type="password" autocomplete="current-password" required :label="__('platform::sign-in.password')" />
                    <div class="ob-gate-actions">
                        <x-ui::button>{{ __('platform::sign-in.continue') }}</x-ui::button>
                        @if ($allowsPasskeys)
                            <x-ui::button variant="outline" :href="route('sign_in')">{{ __('platform::sign-in.back_to_passkey') }}</x-ui::button>
                        @endif
                    </div>
                </div>
            </fieldset>
            <fieldset data-step hidden disabled>
                <div class="ob-gate-step">
                    <h1>{{ __('platform::sign-in.code_title') }}</h1>
                    <p>{{ __('platform::sign-in.code_intro') }}</p>
                    <div id="code-step" class="ob-gate-result">
                        @include('platform::sign-in.code', ['hasFailed' => false, 'minutes' => null])
                    </div>
                    <div class="ob-gate-actions">
                        <x-ui::button>{{ __('platform::sign-in.sign_in') }}</x-ui::button>
                        <x-ui::button variant="outline" type="button" data-back>{{ __('platform::sign-in.back_to_password') }}</x-ui::button>
                    </div>
                </div>
            </fieldset>
        </form>
    </ob-steps>
</x-ui::gate>
