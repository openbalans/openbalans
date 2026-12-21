<?php

declare(strict_types=1);

use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Runner\BankAccountMask;
use Tests\Support\Actions\ActsOnNotes;
use Tests\Support\Actions\Probe;

pest()->use(ActsOnNotes::class);

// The IBANs are the published examples of their countries.
it('masks an IBAN and keeps the rest of the text (SEC-12)', function (string $text, string $masked): void {
    expect(BankAccountMask::in(['x' => $text]))->toBe(['x' => $masked]);
})->with([
    'alone' => ['NL91ABNA0417164300', 'NL****4300'],
    'with spaces and other text' => ['Bank NL91 ABNA 0417 1643 00, rent', 'Bank NL****4300, rent'],
    'followed by a word' => ['NL91 ABNA 0417 1643 00 savings', 'NL****4300 savings'],
    'followed by a year' => ['NL91ABNA0417164300 2026', 'NL****4300 2026'],
    'small letters' => ['naar nl91abna0417164300', 'naar nl****4300'],
    'spaces in odd places' => ['NL 91 ABNA  04 17 16 43 00', 'NL****4300'],
    'hard spaces' => ["NL91\u{A0}ABNA\u{A0}0417\u{A0}1643\u{A0}00", 'NL****4300'],
    'dots and dashes' => ['NL91.ABNA.0417.1643.00 NL91-ABNA-0417-1643-00', 'NL****4300 NL****4300'],
    'underscores' => ['NL91_ABNA_0417_1643_00', 'NL****4300'],
    'two' => ['NL91ABNA0417164300/BE68 5390 0754 7034', 'NL****4300/BE****7034'],
    'glued to a word' => ['IBANNL91ABNA0417164300', 'IBANNL****4300'],
    'Norway, the shortest' => ['NO93 8601 1117 947', 'NO****7947'],
    'letters near the end' => ['MT84 MALT 0110 0001 2345 MTLC AST0 01S', 'MT****001S'],
    'France' => ['FR14 2004 1010 0505 0001 3M02 606', 'FR****2606'],
    'typing error' => ['NL91ABNA0417164301', 'NL****4301'],
    'typing error, with spaces and text' => ['NL91 ABNA 0417 1643 01 rent', 'NL****4301 rent'],
    'glued to much text' => ['NL91ABNA0417164300huurkantoorpandjanuari', 'NL****4300huurkantoorpandjanuari'],
    'behind a long reference' => ['INV202600123456789012345678901234567890 NL91ABNA0417164300', 'INV202600123456789012345678901234567890 NL****4300'],
    'glued to a reference that looks like one' => ['DE12345678901234567890NL91ABNA0417164300', 'DE12345678901234567890NL****4300'],
    'partly inside another number that is right' => ['DE891234567890NL91ABNA0417164300', 'DE****4300'],
    'all kinds of dashes and slashes' => ["NL91\u{2011}ABNA\u{2013}0417/1643\\00", 'NL****4300'],
    'invisible joiners' => ["NL91\u{200B}ABNA\u{200C}0417\u{200D}16\u{2060}43\u{FEFF}00", 'NL****4300'],
    'VAT number next to an IBAN' => ['NL123456789B01 BE68539007547034', 'NL123456789B01 BE****7034'],
    'after an emoji' => ["\u{1F600}NL91ABNA0417164300\u{1F600}", "\u{1F600}NL****4300\u{1F600}"],
]);

it('leaves other values alone', function (mixed $value): void {
    expect(BankAccountMask::in(['x' => $value]))->toBe(['x' => $value]);
})->with([
    null, true, 91_041_716_430_012, '', 'Bank USD',
    'Omzet in 2026 was 12.345,67 en in 2025 was 10.000,00',
    'Omzet in 2026 was 112.345,67',
    'INV2026001234 dubbel geboekt',
    'btw NL123456789B01 gewijzigd',
    'NL123456789B01 naar NL987654321B02',
    'op 01-12-2026 12.500 euro',
    'de 65 kantoor januari klant met huur omzet',
    'op 0199ab12-3456-7890-8123-456789012345',
    'wrong checksum outside the Netherlands' => 'BE68539007547035',
    'country without IBAN' => 'US68539007547034',
    'one character short' => 'BE6853900754703',
    // Part of it has the length and the checksum of a German number.
    'uuid that looks like one' => '01999607-26ee-7873-d2ee-8a0563beef96',
    'op 31 12 2026 factuur 20260012345',
    'factuur 20260012345678', 'order 12345678901234567890',
    'uuid' => '0199ab12-3456-7890-8123-456789012345',
    'checksum' => 'ab12345678901234567890123456789012345678901234567890123456789012',
    'BLimBanRba', '2026-12-31',
]);

it('masks everything it cannot read', function (): void {
    expect(BankAccountMask::in(['x' => "\xff NL91ABNA0417164300"]))->toBe(['x' => '****']);
});

it('stays fast on long text that keeps looking like an IBAN', function (): void {
    $text = str_repeat('ab12 c d e f g h i j k l m n ', 800);
    $start = hrtime(true);

    // Milliseconds. It was 24 seconds when every start looked at all the text after it.
    expect(BankAccountMask::in(['x' => $text.'NL91ABNA0417164300']))->toBe(['x' => $text.'NL****4300'])
        ->and((hrtime(true) - $start) / 1e9)->toBeLessThan(5);
});

it('does not break an action on letters that only look like a country', function (string $name): void {
    $this->grant(Permission::Post);
    $this->probe(fn (Changes $log): Changes => $log->of('note', 1)->changed('name', null, $name));
    $this->act(Probe::class, ['id' => 1]);

    expect(json_decode((string) $this->logged()->last()->changes, true))->toBe(['name' => ['old' => null, 'new' => $name]]);
})->with(["\u{17F}a12 b c d e f g h i j k l m", "\u{212A}w12 b c d e f g h i j k l m n o p q r s t u v w x y z"]);

it('looks in lists', function (): void {
    expect(BankAccountMask::in(['reason' => 'x NL91ABNA0417164300', 'changes' => ['name' => ['old' => null, 'new' => 'NL91ABNA0417164300']]]))
        ->toBe(['reason' => 'x NL****4300', 'changes' => ['name' => ['old' => null, 'new' => 'NL****4300']]]);
});

it('stores no full bank account number in the log of any action (SEC-12)', function (): void {
    $this->grant(Permission::Post);
    $this->probe(fn (Changes $log): Changes => $log->of('note', 1)->changed('name', 'Bank NL91 ABNA 0417 1643 00', 'be68539007547034 savings')->changed('amount', 5, null));
    $this->act(Probe::class, ['id' => 1], 'Moved from NL91ABNA0417164300');
    $row = $this->logged()->last();

    expect(json_decode((string) $row->changes, true))->toBe(['name' => ['old' => 'Bank NL****4300', 'new' => 'be****7034 savings'], 'amount' => ['old' => 5, 'new' => null]])
        ->and($row->reason)->toBe('Moved from NL****4300');
});
