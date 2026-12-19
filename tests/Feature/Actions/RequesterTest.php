<?php

declare(strict_types=1);

use Openbalans\Platform\Actions\Entrance;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Administrations\CurrentAdministration;
use Openbalans\Platform\Queue\JobContext;
use Openbalans\Platform\Trace;

it('survives as text, with the one it acts for', function (): void {
    $requester = new Requester(RequesterKind::Ai, 'assistant', new Requester(RequesterKind::User, '5'));

    expect(Requester::parse('ai:assistant', 'user:5'))->toEqual($requester)
        ->and((string) $requester)->toBe('ai:assistant');
});

it('does not guess a requester it cannot read', function (?string $requester, ?string $onBehalfOf): void {
    expect(Requester::parse($requester, $onBehalfOf))->toBeNull();
})->with([
    'none' => [null, null],
    'no kind' => ['5', null],
    'unknown kind' => ['robot:5', null],
    'no id' => ['user:', null],
    'id that is not allowed' => ['user:jan@example.org', null],
    'AI on its own' => ['ai:assistant', null],
    'AI behind another' => ['user:1', 'ai:assistant'],
    'broken second' => ['ai:assistant', 'nobody'],
]);

it('refuses an id that could be personal data, and a chain', function (Closure $make): void {
    expect($make)->toThrow(InvalidArgumentException::class);
})->with([
    'email address' => [fn (): Requester => new Requester(RequesterKind::User, 'jan@example.org')],
    'too long' => [fn (): Requester => new Requester(RequesterKind::User, str_repeat('a', 51))],
    'AI without a person' => [fn (): Requester => new Requester(RequesterKind::Ai, 'a')],
    'AI for a key' => [fn (): Requester => new Requester(RequesterKind::Ai, 'a', new Requester(RequesterKind::ApiKey, 'b'))],
    'chain' => [fn (): Requester => new Requester(RequesterKind::System, 'a', new Requester(RequesterKind::ApiKey, 'b', new Requester(RequesterKind::User, '1')))],
]);

it('restores who was there before, also after a failure', function (): void {
    $trace = app(Trace::class);
    $outer = new Requester(RequesterKind::System, 'import');
    $seen = app(Entrance::class)->enter(EntryPoint::Command, $outer, 1, function () use ($trace): array {
        $correlation = $trace->correlationId();
        rescue(fn () => app(Entrance::class)->enter(EntryPoint::Api, new Requester(RequesterKind::User, '2'), 2, fn (): never => throw new RuntimeException), report: false);

        return [$trace->requester(), $trace->entryPoint(), app(CurrentAdministration::class)->id(), $correlation === $trace->correlationId()];
    });

    expect($seen)->toBe(['system:import', EntryPoint::Command, 1, true])
        ->and($trace->requester())->toBeNull()->and($trace->entryPoint())->toBeNull();
});

it('carries on whose behalf to a job, with the job as entry point (QUE-2)', function (): void {
    $payload = app(Entrance::class)->enter(
        EntryPoint::Screen, Requester::parse('ai:assistant', 'user:5'), 1, fn (): string => app(JobContext::class)->capture(),
    );

    $seen = app(JobContext::class)->during($payload, fn (): array => [app(Trace::class)->requester(), app(Trace::class)->onBehalfOf(), app(Trace::class)->entryPoint()]);

    expect($seen)->toBe(['ai:assistant', 'user:5', EntryPoint::Job])->and(app(Trace::class)->onBehalfOf())->toBeNull();
});

it('lets only AI in through MCP (MCP-2)', function (): void {
    $enter = fn (Requester $requester): string => app(Entrance::class)->enter(EntryPoint::Mcp, $requester, 1, fn (): string => 'in');
    $user = new Requester(RequesterKind::User, '1');

    expect($enter(new Requester(RequesterKind::Ai, 'assistant', $user)))->toBe('in')
        ->and(fn (): string => $enter($user))->toThrow(InvalidArgumentException::class);
});
