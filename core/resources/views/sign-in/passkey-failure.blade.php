@if ($minutes !== null)
    @include('openbalans::sign-in.wait')
@endif
<x-openbalans::alert data-failure :hidden="$isHidden" :title="__('openbalans::sign-in.passkey_failed')" :meaning="__('openbalans::sign-in.not_signed_in')" :advice="__('openbalans::sign-in.passkey_advice')" />
