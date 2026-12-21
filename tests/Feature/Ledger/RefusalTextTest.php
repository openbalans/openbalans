<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Lang;
use Openbalans\Core\Ledger\Actions\LedgerRefusal;

it('explains every refusal in Dutch and English (API-4, UX-5)', function (string $locale): void {
    $codes = array_values(new ReflectionClass(LedgerRefusal::class)->getConstants());
    $texts = Lang::get('openbalans::refusals', [], $locale, false);

    expect(array_keys($texts))->toEqualCanonicalizing($codes)
        ->and(array_filter($texts, fn (string $text): bool => preg_match('/^\p{Lu}.+\.$/u', $text) !== 1))->toBe([])
        ->and(array_unique($texts))->toBe($texts);
})->with(['nl', 'en']);

it('uses no bookkeeping words that an entrepreneur does not know (UX-2)', function (): void {
    expect(preg_grep('/\b(debet|credit|grootboek|memoriaal)\b/i', Lang::get('openbalans::refusals', [], 'nl', false)))->toBe([]);
});
