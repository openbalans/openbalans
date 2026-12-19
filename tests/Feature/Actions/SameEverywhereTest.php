<?php

declare(strict_types=1);

use Openbalans\Contracts\Actions\Output;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Administrations\CurrentAdministration;
use PHPUnit\Framework\ExpectationFailedException;
use Tests\Support\Actions\ActsOnNotes;
use Tests\Support\Actions\CreateNote;
use Tests\Support\Actions\DeleteNote;
use Tests\Support\Actions\EntryPoints\EntryPointFixture;
use Tests\Support\Actions\EntryPoints\ProvenCall;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\Actions\EntryPoints\ScreenFixture;
use Tests\Support\Actions\NoteOutput;
use Tests\Support\Actions\ReadNote;
use Tests\Support\Actions\RenameNote;

pest()->use(ActsOnNotes::class);

beforeEach(fn () => app(CurrentAdministration::class)->set($this->a->id));

it('proves the same output, refusals and log through every entry point (ARC-2)', function (): void {
    SameEverywhere::prove(CreateNote::class, ['body' => " a\nb ", 'views' => 5, 'urgent' => false], new NoteOutput(0, "a\nb"), generated: ['id']);
    SameEverywhere::prove(CreateNote::class, ['body' => str_repeat('a', 21), 'extra' => 1], new Refused(Refused::INVALID_INPUT, ['body' => 'too_long', 'extra' => 'unknown']));
    SameEverywhere::prove(RenameNote::class, ['id' => $this->noteOfA->id, 'body' => 'new'], new NoteOutput($this->noteOfA->id, 'new'), 'Typing error');
    SameEverywhere::prove(RenameNote::class, ['id' => $this->noteOfA->id, 'body' => 'new'], new Refused(Refused::INVALID_INPUT, ['reason' => 'required']));
    SameEverywhere::prove(RenameNote::class, ['id' => $this->noteOfB->id, 'body' => 'new'], new Refused(Refused::NOT_FOUND), 'Typing error');
});

it('proves reading, also by AI on behalf of a person (AUD-4)', function (): void {
    $output = new NoteOutput($this->noteOfA->id, 'from A');

    SameEverywhere::prove(ReadNote::class, ['id' => $this->noteOfA->id], $output);
    SameEverywhere::prove(ReadNote::class, ['id' => $this->noteOfA->id], $output, requester: new Requester(RequesterKind::Ai, 'assistant', new Requester(RequesterKind::User, '1')));
});

it('carries null as an empty field', function (): void {
    SameEverywhere::prove(CreateNote::class, ['body' => 'x', 'views' => null], new NoteOutput(0, 'x'), generated: ['id']);
    SameEverywhere::prove(CreateNote::class, ['body' => null], new Refused(Refused::INVALID_INPUT, ['body' => 'required']));
});

it('proves that only the screen runs what needs confirmation (MCP-3)', function (): void {
    SameEverywhere::prove(DeleteNote::class, ['id' => $this->noteOfA->id], new NoteOutput($this->noteOfA->id, 'from A'));
});

it('leaves the data as it was', function (): void {
    SameEverywhere::prove(RenameNote::class, ['id' => $this->noteOfA->id, 'body' => 'new'], new NoteOutput($this->noteOfA->id, 'new'), 'Typing error');

    expect($this->bodyOfA())->toBe('from A')->and($this->logged())->toHaveCount(0);
});

it('fails when an entry point deviates', function (Closure $send, string $message): void {
    $deviating = new readonly class($send) implements EntryPointFixture
    {
        public function __construct(private Closure $send) {}

        public function entryPoint(): EntryPoint
        {
            return EntryPoint::Api;
        }

        public function send(ProvenCall $call): array
        {
            return ($this->send)($call);
        }
    };

    expect(fn () => SameEverywhere::through(
        [new ScreenFixture, $deviating], RenameNote::class, ['id' => $this->noteOfA->id, 'body' => 'new'], new NoteOutput($this->noteOfA->id, 'new'), 'Typing error',
    ))->toThrow(ExpectationFailedException::class, $message);
})->with([
    'other output' => [function (ProvenCall $call): array {
        $answer = $call->enter(EntryPoint::Api, $call->input, $call->reason);
        $answer['output']['id'] = (string) $answer['output']['id'];

        return $answer;
    }, 'another answer'],
    'hidden refusal' => [fn (ProvenCall $call): array => ['output' => ['id' => $call->input['id'], 'body' => 'new']], 'log entry is missing'],
    'other input' => [fn (ProvenCall $call): array => $call->enter(EntryPoint::Api, [...$call->input, 'body' => 'other'], $call->reason), 'another answer'],
    'other reason' => [fn (ProvenCall $call): array => $call->enter(EntryPoint::Api, $call->input, 'Because'), 'another log entry'],
    'other requester' => [fn (ProvenCall $call): array => new ProvenCall($call->action, $call->input, $call->reason, new Requester(RequesterKind::User, '2'), $call->administration)
        ->enter(EntryPoint::Api, $call->input, $call->reason), 'another requester'],
    'wrong entry point' => [fn (ProvenCall $call): array => $call->enter(EntryPoint::Screen, $call->input, $call->reason), 'another entry point'],
]);

it('refuses output that holds more than plain data', function (): void {
    ProvenCall::describe(fn (): Output => new readonly class(new stdClass) implements Output
    {
        public function __construct(public stdClass $model) {}
    });
})->throws(LogicException::class, 'not plain data');
