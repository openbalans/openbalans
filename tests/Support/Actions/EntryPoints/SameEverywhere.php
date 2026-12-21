<?php

declare(strict_types=1);

namespace Tests\Support\Actions\EntryPoints;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Administrations\CurrentAdministration;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Runner\Definition;
use Openbalans\Core\Runner\FreshSignIn;
use Openbalans\Core\Runner\Permissions;
use Openbalans\Core\Trace;
use Tests\Support\Actions\FixedPermissions;
use Tests\Support\Members\AlwaysFresh;
use Tests\Support\Members\NoFreshSignIn;

/** Proves that an action behaves the same through every entry point (ARC-2). Every action of the core and the extensions needs it. */
final class SameEverywhere
{
    /**
     * @param  class-string<Action<Input, Output>>  $action
     * @param  array<mixed>  $input
     * @param  Output|Refused  $expected  what a person has to do is expected to be refused elsewhere
     * @param  list<string>  $generated  output fields that differ per run, such as a new id
     * @param  bool  $isLogged  false for an action that may leave no entry when it succeeds, as its ADR explains; then there must be none
     */
    public static function prove(
        string $action,
        array $input,
        Output|Refused $expected,
        ?string $reason = null,
        array $generated = [],
        Requester $requester = new Requester(RequesterKind::User, '1'),
        bool $isLogged = true,
    ): void {
        self::through([new ScreenFixture, new ApiFixture, new McpFixture, new JobFixture, new CommandFixture], $action, $input, $expected, $reason, $generated, $requester, $isLogged);
    }

    /**
     * Only for the tests of this class: an action needs the proof through every entry point.
     *
     * @param  list<EntryPointFixture>  $through
     * @param  class-string<Action<Input, Output>>  $action
     * @param  array<mixed>  $input
     * @param  list<string>  $generated
     */
    public static function through(
        array $through,
        string $action,
        array $input,
        Output|Refused $expected,
        ?string $reason = null,
        array $generated = [],
        Requester $requester = new Requester(RequesterKind::User, '1'),
        bool $isLogged = true,
    ): void {
        $call = new ProvenCall(
            $action, $input, $reason, $requester,
            Definition::of($action)->operation->scope === Scope::Administration ? app(CurrentAdministration::class)->id() : null,
        );

        app()->instance(FreshSignIn::class, new AlwaysFresh);
        self::compare($call, $through, Permission::cases(), $expected, $generated, $isLogged);
        self::compare($call, $through, [], new Refused(Refused::FORBIDDEN), []);
        app()->instance(FreshSignIn::class, new NoFreshSignIn);

        if (Definition::of($action)->operation->needsFreshSignIn) {
            self::compare($call, $through, Permission::cases(), new Refused(Refused::NEEDS_FRESH_SIGN_IN), []);
        }
    }

    /**
     * @param  list<EntryPointFixture>  $through
     * @param  list<Permission>  $granted
     * @param  list<string>  $generated
     */
    private static function compare(ProvenCall $call, array $through, array $granted, Output|Refused $expected, array $generated, bool $isLogged = true): void
    {
        app()->instance(Permissions::class, new FixedPermissions($granted));
        $first = [];

        foreach ($through as $fixture) {
            $entryPoint = $fixture->entryPoint();
            $own = $call->by(self::requester($entryPoint, $call->requester));
            $outcome = match (true) {
                $own->requester->kind === RequesterKind::System && $entryPoint !== EntryPoint::Command => new Refused(Refused::FORBIDDEN),
                $granted !== [] && self::needsPerson($own, $entryPoint) => new Refused(Refused::NEEDS_CONFIRMATION),
                default => $expected,
            };
            [$answer, $log] = self::observe($fixture, $own, $generated);
            $name = "{$call->action} through {$entryPoint->value}";
            $last = array_last($log) ?? [];

            $wanted = ProvenCall::describe(fn (): Output => $outcome instanceof Refused ? throw $outcome : $outcome);
            expect($answer)->toBe(self::hide($wanted, $generated), "{$name}: another answer than expected.");

            if (! $isLogged && $outcome instanceof Output) {
                expect($log)->toBe([], "{$name}: a log entry that should not be there.");

                continue;
            }

            expect($log)->not->toBe([], "{$name}: the log entry is missing.")
                ->and(array_unique(array_column($log, 'entry_point')))->toBe([$entryPoint->value], "{$name}: another entry point in the log.")
                ->and(array_unique(array_column($log, 'requester')))->toBe([(string) $own->requester], "{$name}: another requester in the log.")
                ->and(array_unique(array_column($log, 'on_behalf_of')))->toBe([$own->requester->onBehalfOf?->__toString()], "{$name}: on behalf of another in the log.")
                ->and([$last['result'], $last['refusal']])->toBe($outcome instanceof Refused ? ['refused', $outcome->refusal] : ['succeeded', null], "{$name}: another result in the log.");

            $entries = Arr::map($log, fn (array $entry): array => Arr::except($entry, ['entry_point', 'requester', 'on_behalf_of']));
            $group = $outcome instanceof Refused ? $outcome->refusal : 'output';
            $first[$group] ??= $entries;
            expect($entries)->toBe($first[$group], "{$name}: another log entry than the first entry point.");
        }
    }

    /** MCP is for AI only, so there the AI asks on behalf of the person, or of somebody when the system asks elsewhere. */
    private static function requester(EntryPoint $entryPoint, Requester $requester): Requester
    {
        return $entryPoint === EntryPoint::Mcp && $requester->kind !== RequesterKind::Ai
            ? new Requester(RequesterKind::Ai, 'assistant', $requester->kind === RequesterKind::System ? new Requester(RequesterKind::User, '1') : $requester->onBehalfOf ?? $requester)
            : $requester;
    }

    private static function needsPerson(ProvenCall $call, EntryPoint $entryPoint): bool
    {
        $operation = Definition::of($call->action)->operation;

        return $call->requester->kind === RequesterKind::Ai && in_array($operation->permission, [Permission::Post, Permission::Manage], true)
            || $operation->needsConfirmation && ($entryPoint !== EntryPoint::Screen || $call->requester->kind !== RequesterKind::User);
    }

    /**
     * Every entry point starts from the same data, because its changes are rolled back.
     *
     * @param  list<string>  $generated
     * @return array{array<string, mixed>, list<array<string, string|null>>}
     */
    private static function observe(EntryPointFixture $fixture, ProvenCall $call, array $generated): array
    {
        $administration = app(CurrentAdministration::class);
        app(Trace::class)->set(null, null);
        $administration->set(null);
        $table = $call->administration === null ? 'security_log' : 'action_log';
        DB::beginTransaction();

        try {
            $last = (int) DB::table($table)->max('id');
            $answer = $fixture->send($call);
            $rows = DB::table($table)->where('id', '>', $last)->orderBy('id')->get();
        } finally {
            DB::rollBack();
            $administration->set($call->administration);
        }

        $made = array_map(strval(...), array_filter(Arr::only((array) ($answer['output'] ?? []), $generated), is_scalar(...)));
        $log = $rows->map(function (object $row) use ($made): array {
            // These differ per call. The moment to delete follows from occurred_at; SecurityLogTest checks it.
            $entry = Arr::except((array) $row, ['id', 'call_id', 'occurred_at', 'correlation_id', 'delete_after']);
            $entry['subject_id'] = in_array($entry['subject_id'], $made, true) ? '(generated)' : $entry['subject_id'];

            return Arr::map($entry, fn (mixed $value): ?string => $value === null ? null : (string) $value);
        })->all();

        expect($rows->pluck('correlation_id')->unique()->count())->toBeLessThanOrEqual(1, 'One call has one correlation id.');

        return [self::hide($answer, $generated), $log];
    }

    /**
     * @param  array<string, mixed>  $answer
     * @param  list<string>  $generated
     * @return array<string, mixed>
     */
    private static function hide(array $answer, array $generated): array
    {
        if (isset($answer['output'])) {
            $answer['output'] = Arr::map((array) $answer['output'], fn (mixed $value, string $field): mixed => in_array($field, $generated, true) ? get_debug_type($value) : $value);
        }

        return $answer;
    }
}
