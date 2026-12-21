@props(['nightFrom' => null])
<div {{ $attributes->class('ob-lockup') }}>
    <picture>
        @if ($nightFrom)
            <source media="(min-width: {{ $nightFrom }})" srcset="{{ asset('vendor/openbalans/images/openbalans-mark-wit.svg') }}">
        @endif
        <source media="(prefers-color-scheme: dark)" srcset="{{ asset('vendor/openbalans/images/openbalans-mark-wit.svg') }}">
        <img src="{{ asset('vendor/openbalans/images/openbalans-mark.svg') }}" alt="" width="38" height="26">
    </picture>
    <span><b>open</b>balans</span>
</div>
