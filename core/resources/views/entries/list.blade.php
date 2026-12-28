@php
    use Illuminate\Support\Carbon;
    use Openbalans\Core\Ledger\Http\EntryView;
    use Openbalans\Core\Ui\AmountText;

    $locale = app()->getLocale();
@endphp
<section class="ob-books-list" aria-labelledby="entries-title">
    <div class="ob-books-head">
        <p>{{ $books->name }}</p>
        @if ($view)
            <h2 id="entries-title">{{ __('openbalans::entries.title') }}</h2>
        @else
            <h1 id="entries-title">{{ __('openbalans::entries.title') }}</h1>
        @endif
    </div>

    @if ($done && ! $view)
        <p class="ob-books-done" role="status" tabindex="-1" autofocus>{{ $done }}</p>
    @endif

    @if ($list->entries === [])
        <div class="ob-books-empty">
            <h2>{{ __('openbalans::entries.empty') }}</h2>
            <p>{{ __('openbalans::entries.empty_text') }}</p>
        </div>
    @else
        <div class="ob-entry-head" aria-hidden="true">
            <span>{{ __('openbalans::entries.column_date') }}</span>
            <span>{{ __('openbalans::entries.column_entry') }}</span>
            <span>{{ __('openbalans::entries.column_amount') }}</span>
        </div>
        <ol class="ob-entry-list">
            @foreach ($list->entries as $summary)
                @php($state = EntryView::state($summary->status, $summary->proposedBy))
                <li>
                    <a class="ob-entry-row ob-state-{{ $state }}"{!! $view?->entry->id === $summary->id ? ' aria-current="true"' : '' !!} href="{{ route('entries.show', array_filter(['administration' => $books->administration, 'entry' => $summary->id, 'after' => $after])) }}">
                        <time datetime="{{ $summary->entryDate }}">{{ Carbon::parse($summary->entryDate)->locale($locale)->isoFormat('D MMM') }}</time>
                        <span class="ob-entry-what">
                            <b>{{ $summary->description }}</b>
                            <span>{{ $journals[$summary->journal] ?? '' }}</span>
                            <span class="ob-entry-tags">
                                @include('openbalans::entries.state', ['state' => $state])
                                @unless ($summary->balanced)
                                    <span class="ob-entry-off"><span aria-hidden="true">✕</span> {{ __('openbalans::entries.not_adding_up') }}</span>
                                @endunless
                                @if ($summary->number)
                                    <span class="ob-entry-number">{{ $summary->number }}</span>
                                @endif
                            </span>
                        </span>
                        <span class="ob-num">{{ AmountText::of($summary->debitTotal, $summary->baseExponent, $summary->baseCurrency, $locale) }}</span>
                    </a>
                </li>
            @endforeach
        </ol>
    @endif

    @if ($list->next || $after)
        <div class="ob-books-pages">
            @if ($after)
                <a href="{{ route('entries', ['administration' => $books->administration]) }}">{{ __('openbalans::entries.newest') }}</a>
            @endif
            @if ($list->next)
                <a href="{{ route('entries', ['administration' => $books->administration, 'after' => $list->next]) }}" rel="next">{{ __('openbalans::entries.next') }}</a>
            @endif
        </div>
    @endif
</section>
