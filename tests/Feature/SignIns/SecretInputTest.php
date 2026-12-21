<?php

declare(strict_types=1);

use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Secret;
use Openbalans\Core\Runner\InputReader;
use Openbalans\Core\Runner\InvalidAction;
use Openbalans\Core\Runner\PlainData;

final readonly class SecretFixture implements Input
{
    public function __construct(#[Secret(10)] #[SensitiveParameter] public string $secret) {}
}

final readonly class OpenSecretFixture implements Input
{
    public function __construct(#[Secret(10)] public string $secret) {}
}

it('leaves a secret exactly as it is', function (string $secret): void {
    expect(InputReader::read(SecretFixture::class, ['secret' => $secret])->secret)->toBe($secret);
})->with(['spaces' => '  a b  ', 'only spaces' => '   ', 'line ends' => "a\r\nb\n", 'invisible' => "\u{200B}a\u{202E}\0", 'not UTF-8' => "a\xff", 'ten emoji' => str_repeat('🧀', 10)]);

it('refuses a secret without repeating it', function (array $input, string $code): void {
    try {
        InputReader::read(SecretFixture::class, $input);
        $this->fail('Not refused.');
    } catch (Refused $refused) {
        expect($refused->fields)->toBe(['secret' => $code])->and((string) $refused)->not->toContain('hidden');
    }
})->with([
    'missing' => [[], 'required'], 'null' => [['secret' => null], 'required'], 'empty' => [['secret' => ''], 'required'],
    'too long' => [['secret' => 'hidden12345'], 'too_long'], 'number' => [['secret' => 5], 'wrong_type'], 'list' => [['secret' => ['hidden']], 'wrong_type'],
]);

it('wants every secret hidden from stack traces (SEC-12)', function (): void {
    PlainData::input(SecretFixture::class);

    expect(fn () => PlainData::input(OpenSecretFixture::class))->toThrow(InvalidAction::class, 'SensitiveParameter');
});

it('only takes a fixed code as the outcome, so no data ends up in the log (SEC-12)', function (string $code): void {
    new Changes()->concluded($code);
})->with(['Not a code', 'iban_NL00', '', "wrong\n", str_repeat('a', 51)])->throws(InvalidArgumentException::class);

it('takes a code of at most 50 characters as the outcome', function (): void {
    expect(new Changes()->concluded(str_repeat('a', 50))->outcome())->toBe(str_repeat('a', 50))->and(new Changes()->outcome())->toBeNull();
});
