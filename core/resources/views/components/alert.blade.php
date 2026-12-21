{{-- What went wrong, what it means and what to do now (UX-5). --}}
@props(['title', 'meaning', 'advice'])
<section role="alert" {{ $attributes->class('ob-alert') }}>
    <div class="ob-alert-head"><span aria-hidden="true">!</span><h2>{{ $title }}</h2></div>
    <p><b>{{ __('openbalans::alert.meaning') }}</b>{{ $meaning }}</p>
    <p><b>{{ __('openbalans::alert.advice') }}</b>{{ $advice }}</p>
</section>
