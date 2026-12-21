<?php

declare(strict_types=1);

use Openbalans\Core\Ui\DutchAmount;

// The same examples drive the browser test of <ob-amount-input>, so both sides agree.
$examples = json_decode((string) file_get_contents(__DIR__.'/../Fixtures/amounts.json'), true);

it('reads Dutch notation as whole cents (LED-3)', function (string $text, ?string $decimal): void {
    $cents = $decimal === null ? null : (int) str_replace('.', '', $decimal);

    expect(DutchAmount::toCents($text))->toBe($cents);
})->with(array_map(null, array_map(strval(...), array_keys($examples)), array_values($examples)));
