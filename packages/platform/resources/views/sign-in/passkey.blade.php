<x-ui::gate :title="__('platform::sign-in.title')" :slogan="__('platform::sign-in.slogan')" :host="$host">
    <ob-passkey challenge="{{ route('sign_in.passkey.start') }}">
        <form method="post" action="{{ route('sign_in.passkey') }}" hx-post="{{ route('sign_in.passkey') }}" hx-target="#passkey-failure" hx-swap="innerHTML" hx-sync="this:drop" hx-nonce="{{ Vite::cspNonce() }}">
            <div class="ob-gate-step ob-gate-welcome">
                <h1>{{ __('platform::sign-in.welcome') }}</h1>
                <p>
                    <span class="ob-only-small">{{ __('platform::sign-in.passkey_small') }}</span>
                    <span class="ob-only-large">{{ __('platform::sign-in.passkey_large') }}</span>
                </p>
                <div id="passkey-failure" class="ob-gate-result" aria-live="polite">
                    @include('platform::sign-in.passkey-failure', ['minutes' => null, 'isHidden' => true])
                </div>
                <div class="ob-gate-actions">
                    <input type="hidden" name="answer">
                    <x-ui::button>{{ __('platform::sign-in.with_passkey') }}</x-ui::button>
                    <x-ui::button variant="outline" :href="route('sign_in.password')">{{ __('platform::sign-in.with_password') }}</x-ui::button>
                </div>
            </div>
        </form>
    </ob-passkey>
</x-ui::gate>
