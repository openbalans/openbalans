{{-- Debit and credit only when asked (UX-2), and without a script: a disclosure of the browser (DS-4). --}}
<details class="ob-card ob-entry-lines">
    <summary>
        <span class="ob-entry-show">{{ __('openbalans::entries.show') }}</span>
        <span class="ob-entry-hide">{{ __('openbalans::entries.hide') }}</span>
        <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"/></svg>
    </summary>
    <p class="ob-entry-meta">{{ $entry->number ? __('openbalans::entries.entry_of', ['number' => $entry->number, 'journal' => $view->journal]) : __('openbalans::entries.entry_draft', ['journal' => $view->journal]) }}</p>
    <table class="ob-entry-table">
        <thead>
            <tr>
                <th scope="col">{{ __('openbalans::entries.account_column') }}</th>
                <th scope="col" class="ob-num">{{ __('openbalans::entries.debit') }}</th>
                <th scope="col" class="ob-num">{{ __('openbalans::entries.credit') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($view->lines as $line)
                <tr>
                    <th scope="row">{{ $line['code'] }} {{ $line['name'] }}@include('openbalans::entries.line-extra')</th>
                    <td class="ob-num">{{ $cell($line['debit']) }}</td>
                    <td class="ob-num">{{ $cell($line['credit']) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <th scope="row">{{ __('openbalans::entries.total') }}</th>
                <td class="ob-num">{{ $cell($view->total) }}</td>
                <td class="ob-num">{{ $cell($view->credit) }}</td>
            </tr>
        </tfoot>
    </table>
</details>
