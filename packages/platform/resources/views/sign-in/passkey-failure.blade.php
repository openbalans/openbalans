@if ($minutes !== null)
    @include('platform::sign-in.wait')
@endif
<x-ui::alert data-failure :hidden="$isHidden" :title="__('platform::sign-in.passkey_failed')" :meaning="__('platform::sign-in.not_signed_in')" :advice="__('platform::sign-in.passkey_advice')" />
