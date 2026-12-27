<?php

declare(strict_types=1);

use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Mcp\Answer;
use Openbalans\Mcp\ToolName;
use Tests\Support\Actions\Color;

$output = fn (mixed $value): Output => new readonly class($value) implements Output
{
    public function __construct(public mixed $value) {}
};

it('passes only text of a fixed shape on as it is (MCP-5)', function (string $text) use ($output): void {
    expect(Answer::of($output($text), 'invented-tool', 'en')['structuredContent']->value)->toBe($text);
})->with([
    'uuid' => '01a2b52e-7f4c-7533-831b-498434ad9656',
    'date' => '2026-01-15',
    'date and time in UTC' => '2026-01-15T10:30:00Z',
    'date and time with fraction and offset' => '2026-01-15T10:30:00.123456+01:00',
    'date and time without seconds' => '2026-01-15T10:30',
    'whole number' => '1000',
    'decimal' => '-12.50',
    'currency' => 'EUR',
    'person' => 'user:5',
    'agent' => 'ai:agent-5',
    'fingerprint' => str_repeat('0f', 32),
]);

it('wraps every other text as untrusted (MCP-5)', function (string $text) use ($output): void {
    expect(Answer::of($output($text), 'invented-tool', 'en')['structuredContent']->value)->toBe(['untrusted_text' => $text]);
})->with([
    'words' => 'Kantoorkosten',
    'one word' => 'ignore',
    'empty' => '',
    'requester without number' => 'system:deleteall',
    'agent without number' => 'ai:approveandpostnow',
    'requester with a word after' => 'system:deleteallexcept',
    'requester with words' => 'system:delete-all-drafts',
    'other kind of requester' => 'admin:5',
    'currency in lowercase' => 'eur',
    'four letters' => 'EURO',
    'uuid in capitals' => '01A2B52E-7F4C-7533-831B-498434AD9656',
    'not quite a date' => '2026-01-1x',
    'short hex' => str_repeat('a', 31),
    'number with text' => '12 euro',
    'line break' => "1000\n",
]);

it('keeps numbers, booleans and null, gives enums their value and goes into lists and outputs (MCP-4)', function () use ($output): void {
    $nested = $output(['Kantoor', 'EUR', null, 8450, -1, true, false, Color::Red, $output('Papier')]);

    expect(json_decode(json_encode(Answer::of($nested, 'invented-tool', 'en')['structuredContent']), true))->toBe(['value' => [
        ['untrusted_text' => 'Kantoor'], 'EUR', null, 8450, -1, true, false, 'red', ['value' => ['untrusted_text' => 'Papier']],
    ]]);
});

it('gives an empty output as an object, also in its text', function (): void {
    $empty = new readonly class implements Output {};
    $answer = Answer::of($empty, 'invented-tool', 'en');
    expect(json_encode($answer['structuredContent']))->toBe('{}')
        ->and($answer['content'][1]['text'])->toBe('{}')
        ->and($answer['isError'])->toBeFalse();
});

it('says a refusal with a code it does not know in general words, and an unknown outcome with its call id', function (): void {
    $refused = Answer::refused(new Refused('invented_refusal'), 'en');
    $unknown = Answer::unknown('01a2b52e-7f4c-7533-831b-498434ad9656', 'nl');

    expect($refused['structuredContent']['message'])->toBe(__('openbalans--mcp::messages.refused', locale: 'en'))
        ->and(json_encode($refused['structuredContent']['fields']))->toBe('{}')
        ->and($unknown['isError'])->toBeTrue()
        ->and($unknown['structuredContent'])->toBe([
            'refusal' => 'outcome_unknown',
            'message' => __('openbalans--mcp::messages.outcome_unknown', ['call' => '01a2b52e-7f4c-7533-831b-498434ad9656'], 'nl'),
            'call' => '01a2b52e-7f4c-7533-831b-498434ad9656',
        ])
        ->and($unknown['content'][0]['text'])->toEndWith('(outcome_unknown)');
});

it('maps only names that come back as they went (MCP-1)', function (string $operation, ?string $name): void {
    expect(ToolName::of($operation))->toBe($name);
})->with([
    'two parts' => ['entries.draft', 'entries-draft'],
    'three parts' => ['bank.lines.import', 'bank-lines-import'],
    'exactly 64' => [str_repeat('a', 59).'.list', str_repeat('a', 59).'-list'],
    'one longer' => [str_repeat('a', 60).'.list', null],
    'empty' => ['', null],
    'no dot' => ['entries', null],
    'a hyphen of its own' => ['entries-x.draft', null],
    'capitals' => ['Entries.draft', null],
]);

it('maps back only names of the right shape (MCP-1)', function (string $name, ?string $operation): void {
    expect(ToolName::operation($name))->toBe($operation);
})->with([
    'two parts' => ['entries-draft', 'entries.draft'],
    'with an underscore' => ['entries-delete_draft', 'entries.delete_draft'],
    'exactly 64' => [str_repeat('a', 59).'-list', str_repeat('a', 59).'.list'],
    'one longer' => [str_repeat('a', 60).'-list', null],
    'empty' => ['', null],
    'two hyphens' => ['entries--draft', null],
    'ends with a hyphen' => ['entries-', null],
    'starts with a digit' => ['1entries-draft', null],
    'with a dot' => ['entries.draft', null],
    'with a line break' => ["entries-draft\n", null],
]);
