<x-ob::gate :title="__('openbalans::sign-in.title')" :slogan="__('openbalans::sign-in.slogan')" :host="$host">
    <ob-passkey challenge="{{ route('sign_in.passkey.start') }}">
        <form method="post" action="{{ route('sign_in.passkey') }}" hx-post="{{ route('sign_in.passkey') }}" hx-target="#passkey-failure" hx-swap="innerHTML" hx-sync="this:drop" hx-nonce="{{ Vite::cspNonce() }}">
            <div class="ob-gate-step ob-gate-welcome">
                <h1>{{ __('openbalans::sign-in.welcome') }}</h1>
                <p>
                    <span class="ob-only-small">{{ __('openbalans::sign-in.passkey_small') }}</span>
                    <span class="ob-only-large">{{ __('openbalans::sign-in.passkey_large') }}</span>
                </p>
                <div id="passkey-failure" class="ob-gate-result" aria-live="polite">
                    @include('openbalans::sign-in.passkey-failure', ['minutes' => null, 'isHidden' => true])
                </div>
                <div class="ob-gate-actions">
                    <input type="hidden" name="answer">
                    <x-ob::button>{{ __('openbalans::sign-in.with_passkey') }}</x-ob::button>
                    <x-ob::button variant="outline" :href="route('sign_in.password')">{{ __('openbalans::sign-in.with_password') }}</x-ob::button>
                </div>
            </div>
        </form>
    </ob-passkey>
</x-ob::gate>
