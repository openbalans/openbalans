{{-- What a line binds next to its amount in euro: its own text, and its own currency and rate (AI-1). --}}
@use('Illuminate\Support\Carbon')
@use('Openbalans\Core\Ui\AmountText')
@if ($line['description'])
    <span class="ob-line-text">{{ $line['description'] }}</span>
@endif
@if ($foreign = $line['foreign'])
    @php
        $rate = $foreign['rate'] === null || $foreign['basis'] === null ? null : __('openbalans::entries.rate_'.$foreign['basis'], [
            'base' => $view->currency, 'currency' => $foreign['currency'], 'rate' => str_starts_with($locale, 'nl') ? strtr($foreign['rate'], '.', ',') : $foreign['rate'],
        ]);
        $parts = array_filter([
            $foreign['amount'] === null ? null : AmountText::of($foreign['amount'], $foreign['exponent'], $foreign['currency'], $locale),
            $rate,
            $foreign['rateDate'] === null ? null : Carbon::parse($foreign['rateDate'])->locale($locale)->isoFormat('D MMMM YYYY'),
            $foreign['rateSource'],
        ]);
    @endphp
    <span class="ob-line-text">{{ implode(', ', $parts) }}</span>
@endif
