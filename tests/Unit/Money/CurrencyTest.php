<?php

declare(strict_types=1);

use Openbalans\Contracts\Money\Currency;

it('knows how many digits the minor unit of a currency has (LED-3)', function (string $code, int $digits): void {
    $currency = Currency::of($code);

    expect($currency->code)->toBe($code)
        ->and($currency->minorUnitDigits)->toBe($digits);
})->with([
    ['JPY', 0],
    ['EUR', 2],
    ['KWD', 3],
    'withdrawn' => ['BGN', 2],
]);

it('refuses a code it does not know', function (string $code): void {
    expect(fn (): Currency => Currency::of($code))->toThrow(InvalidArgumentException::class, 'Unknown currency code.');
})->with([
    'empty' => '',
    'lower case' => 'eur',
    'surrounding space' => 'EUR ',
    'not assigned' => 'ABC',
    'withdrawn long ago' => 'NLG',
    'funds code' => 'CLF',
    'funds code of the Arab Monetary Fund' => 'XAD',
    'metal' => 'XAU',
    'no currency' => 'XXX',
    'test code' => 'XTS',
]);

// Stored amounts depend on these digits. Add new codes, but never remove or change one.
it('never changes or drops a code', function (): void {
    $frozen = [
        0 => 'BIF CLP DJF GNF ISK JPY KMF KRW PYG RWF UGX VND VUV XAF XOF XPF',
        2 => 'AED AFN ALL AMD ANG AOA ARS AUD AWG AZN BAM BBD BDT BGN BMD BND BOB BRL BSD BTN BWP BYN BZD CAD CDF CHF CNY '
            .'COP CRC CUP CVE CZK DKK DOP DZD EGP ERN ETB EUR FJD FKP GBP GEL GHS GIP GMD GTQ GYD HKD HNL HRK HTG HUF IDR '
            .'ILS INR IRR JMD KES KGS KHR KPW KYD KZT LAK LBP LKR LRD LSL MAD MDL MGA MKD MMK MNT MOP MRU MUR MVR MWK MXN '
            .'MYR MZN NAD NGN NIO NOK NPR NZD PAB PEN PGK PHP PKR PLN QAR RON RSD RUB SAR SBD SCR SDG SEK SGD SHP SLE SOS '
            .'SRD SSP STN SVC SYP SZL THB TJS TMT TOP TRY TTD TWD TZS UAH USD UYU UZS VED VES WST XCD XCG YER ZAR ZMW ZWG',
        3 => 'BHD IQD JOD KWD LYD OMR TND',
    ];
    $expected = [];

    foreach ($frozen as $digits => $codes) {
        $expected += array_fill_keys(explode(' ', $codes), $digits);
    }

    /** @var array{digits: array<string, int>, withdrawn: array<string, string>} $data */
    $data = require dirname(__DIR__, 3).'/packages/contracts/data/currencies.php';

    expect($data['digits'])->toEqualCanonicalizing($expected)
        ->and(array_diff_assoc($expected, $data['digits']))->toBe([])
        ->and(array_diff_key($data['withdrawn'], $data['digits']))->toBe([]);
});

it('knows until when a currency was active', function (string $code, string $date, bool $active): void {
    expect(Currency::of($code)->isActiveOn(new DateTimeImmutable($date)))->toBe($active);
})->with([
    ['EUR', '2026-12-19', true],
    ['HRK', '2022-12-31', true],
    ['HRK', '2023-01-31', true],
    ['HRK', '2023-02-01', false],
    ['ANG', '2025-03-31', true],
    ['ANG', '2025-04-01', false],
    ['BGN', '2026-01-31', true],
    ['BGN', '2026-02-01', false],
]);

it('rebuilds a currency from storage without needing the list', function (): void {
    $currency = Currency::fromStorage('ABC', 4);

    expect($currency->code)->toBe('ABC')
        ->and($currency->minorUnitDigits)->toBe(4)
        ->and($currency->isActiveOn(new DateTimeImmutable('2026-12-19')))->toBeFalse()
        ->and(Currency::fromStorage('JPY', 0)->equals(Currency::of('JPY')))->toBeTrue();
});

it('refuses stored values that cannot be a currency', function (string $code, int $digits): void {
    expect(fn (): Currency => Currency::fromStorage($code, $digits))->toThrow(InvalidArgumentException::class, 'stored currency');
})->with([
    ['eur', 2],
    ['EURO', 2],
    ["EUR\n", 2],
    ['EUR', -1],
    ['EUR', 5],
]);

it('is only equal with the same code and digits', function (): void {
    expect(Currency::of('EUR')->equals(Currency::of('EUR')))->toBeTrue()
        ->and(Currency::of('EUR')->equals(Currency::of('USD')))->toBeFalse()
        ->and(Currency::of('EUR')->equals(Currency::fromStorage('EUR', 3)))->toBeFalse();
});
