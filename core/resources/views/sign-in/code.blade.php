{{-- A failure never says which part was wrong, so a stranger learns nothing (ADR-0010). --}}
@if ($minutes !== null)
    @include('openbalans::sign-in.wait')
@elseif ($hasFailed)
    <x-openbalans::alert :title="__('openbalans::sign-in.failed')" :meaning="__('openbalans::sign-in.not_signed_in')" :advice="__('openbalans::sign-in.failed_advice')" />
@endif
<x-ob::field name="code" type="text" inputmode="numeric" autocomplete="one-time-code" required maxlength="50" is-code :label="__('openbalans::sign-in.code')" :hint="__('openbalans::sign-in.code_hint')" />
