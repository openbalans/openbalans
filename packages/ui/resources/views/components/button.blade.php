@props(['variant' => 'primary', 'href' => null])
@if ($href)
    <a href="{{ $href }}" {{ $attributes->class(['ob-btn', "ob-btn-{$variant}"]) }}>{{ $slot }}</a>
@else
    <button {{ $attributes->class(['ob-btn', "ob-btn-{$variant}"]) }}>{{ $slot }}</button>
@endif
