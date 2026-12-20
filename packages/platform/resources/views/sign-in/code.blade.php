{{-- A failure never says which part was wrong, so a stranger learns nothing (ADR-0010). --}}
@if ($minutes !== null)
    @include('platform::sign-in.wait')
@elseif ($hasFailed)
    <x-ui::alert :title="__('platform::sign-in.failed')" :meaning="__('platform::sign-in.not_signed_in')" :advice="__('platform::sign-in.failed_advice')" />
@endif
<x-ui::field name="code" type="text" inputmode="numeric" autocomplete="one-time-code" required maxlength="50" is-code :label="__('platform::sign-in.code')" :hint="__('platform::sign-in.code_hint')" />
