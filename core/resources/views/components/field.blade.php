@props(['name', 'label', 'hint' => null, 'isCode' => false])
<div @class(['ob-field', 'ob-field-code' => $isCode])>
    <label for="{{ $name }}">{{ $label }}</label>
    <input id="{{ $name }}" name="{{ $name }}" @if ($hint) aria-describedby="{{ $name }}-hint" @endif {{ $attributes }}>
    @if ($hint)
        <span id="{{ $name }}-hint" class="ob-hint">{{ $hint }}</span>
    @endif
</div>
