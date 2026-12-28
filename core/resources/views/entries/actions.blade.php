{{-- One main action within reach of the thumb (UX-3, MOB-3). Confirming an irreversible step names amount and consequence (UX-6),
     in a popover of the browser (DS-4), with the focus on Annuleren. The form sends back what the page showed, which binds the
     confirmation (ADR-0006), so the confirmation names every figure that posting binds besides the amounts in euro (AI-1). --}}
@php
    $kind = $isProposal ? 'reject' : 'delete';
    $extras = array_values(array_filter($view->lines, fn (array $line): bool => $line['description'] !== null || $line['foreign'] !== null));
@endphp
@use('Openbalans\Core\Ui\AmountText')
<div class="ob-entry-actions">
    @if ($may['post'])
        @if ($imbalance)
            <p id="unbalanced" class="ob-entry-why">
                <b><span aria-hidden="true">✕</span> {{ $reason }}</b>
                {{ __('openbalans::entries.unbalanced.button_text') }}
            </p>
            <button type="button" class="ob-btn ob-btn-off" disabled aria-describedby="unbalanced">{{ __($isProposal ? 'openbalans::entries.approve' : 'openbalans::entries.post') }}</button>
        @else
            <button type="button" class="ob-btn ob-btn-primary" popovertarget="confirm-post">{{ __($isProposal ? 'openbalans::entries.approve' : 'openbalans::entries.post') }}</button>
        @endif
    @endif
    @if ($may['delete'])
        <button type="button" class="ob-btn ob-btn-outline" popovertarget="confirm-delete">{{ __("openbalans::entries.{$kind}") }}</button>
    @endif
</div>

@if ($may['post'] && ! $imbalance)
    <div id="confirm-post" class="ob-confirm" popover role="dialog" aria-labelledby="confirm-post-title">
        <h2 id="confirm-post-title">{{ __($isProposal ? 'openbalans::entries.confirm_approve' : 'openbalans::entries.confirm_post', ['amount' => $total]) }}</h2>
        <p>{{ __('openbalans::entries.confirm_post_text') }}</p>
        @if ($extras !== [])
            <p class="ob-confirm-also">{{ __('openbalans::entries.confirm_also') }}</p>
            <ul class="ob-confirm-lines">
                @foreach ($extras as $line)
                    <li><b>{{ $line['code'] }} {{ $line['name'] }}</b>@include('openbalans::entries.line-extra')</li>
                @endforeach
            </ul>
        @endif
        <form method="post" action="{{ route('entries.post', ['administration' => $books->administration, 'entry' => $entry->id]) }}" hx-nonce="{{ Vite::cspNonce() }}">
            <input type="hidden" name="seen" value="{{ $entry->fingerprint }}">
            <button class="ob-btn ob-btn-primary">{{ __('openbalans::entries.confirm_post_yes') }}</button>
        </form>
        <button type="button" class="ob-btn ob-btn-outline" popovertarget="confirm-post" popovertargetaction="hide" autofocus>{{ __('openbalans::entries.cancel') }}</button>
    </div>
@endif
@if ($may['delete'])
    <div id="confirm-delete" class="ob-confirm" popover role="dialog" aria-labelledby="confirm-delete-title">
        <h2 id="confirm-delete-title">{{ __("openbalans::entries.confirm_{$kind}") }}</h2>
        <p>{{ __("openbalans::entries.confirm_{$kind}_text", ['amount' => $total]) }}</p>
        <form method="post" action="{{ route('entries.delete', ['administration' => $books->administration, 'entry' => $entry->id]) }}" hx-nonce="{{ Vite::cspNonce() }}">
            <button class="ob-btn ob-btn-primary">{{ __("openbalans::entries.confirm_{$kind}_yes") }}</button>
        </form>
        <button type="button" class="ob-btn ob-btn-outline" popovertarget="confirm-delete" popovertargetaction="hide" autofocus>{{ __('openbalans::entries.cancel') }}</button>
    </div>
@endif
