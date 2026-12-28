@php
    use Illuminate\Support\Carbon;
    use Illuminate\Support\Facades\Lang;
    use Openbalans\Core\Contracts\Actions\Refused;
    use Openbalans\Core\Ledger\Actions\LedgerRefusal;
    use Openbalans\Core\Ledger\Http\EntryView;
    use Openbalans\Core\Ui\AmountText;

    $entry = $view->entry;
    $state = $view->state;
    $locale = app()->getLocale();
    $euro = fn (string $minor): string => AmountText::of($minor, $view->exponent, $view->currency, $locale);
    $cell = fn (?string $minor): string => $minor === null ? '' : AmountText::number($minor, $view->exponent, $locale);
    $who = function (?string $requester) use ($members): string {
        $who = EntryView::who($requester, $members);

        return $who['name'] ?? __('openbalans::entries.requesters.'.$who['kind']);
    };
    $date = Carbon::parse($entry->entryDate)->locale($locale)->isoFormat('D MMMM YYYY');
    $total = $euro($view->total);
    $imbalance = $view->imbalance;
    $isFinal = $state === 'final';
    $isProposal = $state === 'proposal';
    $channel = 'openbalans::entries.channels.'.$entry->origin->channel;
    $isForbidden = $refusal === Refused::FORBIDDEN;
    // Each refusal of posting in its own plain words, and a general text for any other, so the page never fails (LED-1).
    [$title, $what, $reason] = match (true) {
        $imbalance === null => [null, null, null],
        isset($imbalance['difference']) => ['openbalans::entries.unbalanced.title', __('openbalans::entries.unbalanced.text', ['difference' => $difference = AmountText::of($imbalance['difference'], $imbalance['exponent'], $imbalance['currency'], $locale)]), __('openbalans::entries.unbalanced.button', ['difference' => $difference])],
        $imbalance['refusal'] === LedgerRefusal::TOO_FEW_LINES => ['openbalans::entries.unbalanced.too_few', __('openbalans::entries.unbalanced.too_few_text'), __('openbalans::entries.unbalanced.button_too_few')],
        $imbalance['refusal'] === LedgerRefusal::CURRENCY_EXCHANGE_NOT_ZERO => ['openbalans::entries.unbalanced.exchange', __('openbalans::entries.unbalanced.exchange_text'), __('openbalans::entries.unbalanced.button_exchange')],
        default => ['openbalans::entries.unbalanced.other', __('openbalans::entries.unbalanced.other_text'), __('openbalans::entries.unbalanced.button_other')],
    };
@endphp
<section class="ob-books-panel" id="entry" tabindex="-1" aria-labelledby="entry-title">
    <article class="ob-entry ob-state-{{ $state }}">
        <header class="ob-entry-top">
            <div class="ob-entry-tags">
                @include('openbalans::entries.state', ['state' => $state])
                <span class="ob-entry-number">{{ $entry->number ?? __('openbalans::entries.no_number') }}</span>
                <a class="ob-entry-close" href="{{ $listUrl }}" aria-label="{{ __('openbalans::entries.close') }}">
                    <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </a>
            </div>
            <h1 id="entry-title">{{ $entry->description }}</h1>
            <p>{{ $view->journal }}, {{ $date }}</p>
            <p class="ob-entry-amount ob-num">{{ $total }}</p>
            @if ($isProposal)
                <p class="ob-entry-note"><b>{{ __('openbalans::entries.notes.proposal_lead') }}</b> {{ __('openbalans::entries.notes.proposal') }}</p>
            @elseif (! $isFinal)
                <p class="ob-entry-note">{{ __('openbalans::entries.notes.draft') }}</p>
            @endif
        </header>

        @if ($done)
            <p class="ob-books-done" role="status" tabindex="-1" autofocus>{{ $done }}</p>
        @endif

        @if ($refusal)
            <x-ob::alert
                :title="$isForbidden ? __('openbalans::entries.refused.forbidden') : (Lang::has('openbalans::refusals.'.$refusal) ? __('openbalans::refusals.'.$refusal) : __('openbalans::entries.refused.other'))"
                :meaning="__('openbalans::entries.refused.figures')"
                :advice="__($isForbidden ? 'openbalans::entries.refused.forbidden_advice' : 'openbalans::entries.refused.advice')" />
        @endif

        @if ($imbalance && ! $isFinal)
            {{-- In plain words: debit and credit stay inside the disclosure (UX-2, UX-5). --}}
            <section role="alert" class="ob-alert">
                <div class="ob-alert-head"><span aria-hidden="true">!</span><h2>{{ __($title) }}</h2></div>
                <p><b>{{ __('openbalans::entries.unbalanced.what') }}</b>{{ $what }}</p>
                <p><b>{{ __('openbalans::entries.unbalanced.figures') }}</b>{{ __('openbalans::entries.unbalanced.figures_text') }}</p>
                <p><b>{{ __('openbalans::entries.unbalanced.now') }}</b>{{ __($isProposal ? 'openbalans::entries.unbalanced.now_proposal' : 'openbalans::entries.unbalanced.now_draft') }}</p>
            </section>
        @endif

        {{-- The header already says journal, date and amount, so this only adds the parts (U7). --}}
        <section class="ob-card" aria-labelledby="what">
            <h2 id="what">{{ __('openbalans::entries.what') }}</h2>
            @if ($view->parts === [])
                <p>{{ __('openbalans::entries.what_empty') }}</p>
            @else
                <dl class="ob-card-rows">
                    @foreach ($view->parts as $part)
                        <div><dt>{{ $part['name'] }}</dt><dd class="ob-num">{{ $euro($part['amount']) }}</dd></div>
                    @endforeach
                    @foreach ($view->counter as $part)
                        <div class="ob-card-sum"><dt>{{ $part['name'] }}</dt><dd class="ob-num">{{ $euro($part['amount']) }}</dd></div>
                    @endforeach
                </dl>
            @endif
        </section>

        @include('openbalans::entries.lines')

        <section class="ob-card" aria-labelledby="source">
            <h2 id="source">{{ __('openbalans::entries.source') }}</h2>
            <dl class="ob-card-rows">
                <div><dt>{{ __('openbalans::entries.source_kind') }}</dt><dd>{{ __($entry->source->type === 'manual' ? 'openbalans::entries.manual' : 'openbalans::entries.other_source') }}</dd></div>
                <div><dt>{{ __('openbalans::entries.channel') }}</dt><dd>{{ __(Lang::has($channel) ? $channel : 'openbalans::entries.other_channel') }}</dd></div>
                @if ($entry->origin->onBehalfOf)
                    <div><dt>{{ __('openbalans::entries.on_behalf_of') }}</dt><dd>{{ $who($entry->origin->onBehalfOf) }}</dd></div>
                @endif
                @if ($entry->documentDate)
                    <div><dt>{{ __('openbalans::entries.document_date') }}</dt><dd>{{ Carbon::parse($entry->documentDate)->locale($locale)->isoFormat('D MMMM YYYY') }}</dd></div>
                @endif
                @if ($entry->source->ruleCode)
                    <div><dt>{{ __('openbalans::entries.rule') }}</dt><dd>{{ __('openbalans::entries.rule_version', ['rule' => $entry->source->ruleCode, 'version' => $entry->source->ruleVersion]) }}</dd></div>
                @endif
            </dl>
        </section>

        <section class="ob-card" aria-labelledby="history">
            <h2 id="history">{{ __('openbalans::entries.history') }}</h2>
            <ol class="ob-history">
                @if ($isFinal)
                    <li>
                        <b>{{ __('openbalans::entries.finalized', ['number' => $entry->number]) }}</b>
                        <span>{{ $entry->postedAt ? __('openbalans::entries.at_by', ['at' => Carbon::parse($entry->postedAt)->locale($locale)->isoFormat('D MMM YYYY HH:mm'), 'who' => $who($entry->approvedBy)]) : __('openbalans::entries.by', ['who' => $who($entry->approvedBy)]) }}</span>
                    </li>
                @endif
                @if ($entry->origin->proposedBy && $entry->origin->proposedBy !== $entry->origin->createdBy)
                    <li><b>{{ __('openbalans::entries.proposed') }}</b><span>{{ __('openbalans::entries.by', ['who' => $who($entry->origin->proposedBy)]) }}</span></li>
                @endif
                <li>
                    <b>{{ __('openbalans::entries.created') }}</b>
                    <span>{{ $entry->origin->onBehalfOf ? __('openbalans::entries.by_for', ['who' => $who($entry->origin->createdBy), 'for' => $who($entry->origin->onBehalfOf)]) : __('openbalans::entries.by', ['who' => $who($entry->origin->createdBy)]) }}</span>
                </li>
            </ol>
        </section>

        @if ($isFinal)
            <p class="ob-entry-fixed">{{ __('openbalans::entries.fixed') }}</p>
        @elseif ($may['post'] || $may['delete'])
            @include('openbalans::entries.actions')
        @endif
    </article>
</section>
