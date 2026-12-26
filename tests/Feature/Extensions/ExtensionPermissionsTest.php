<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Core\Actions\Entrance;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Extensions\DisableExtension;
use Openbalans\Core\Actions\Members\ChangeRole;
use Openbalans\Core\Actions\Members\MemberOutput;
use Openbalans\Core\Actions\Members\Role;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Actions\Users\ListUsers;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Runner;
use Openbalans\Core\Queue\JobContext;
use Openbalans\Core\Trace;
use Tests\Support\Actions\CreateNote;
use Tests\Support\Actions\DeleteNote;
use Tests\Support\Actions\NoteOutput;
use Tests\Support\Actions\ReadNote;
use Tests\Support\Actions\RenameNote;
use Tests\Support\Extensions\HasExtensions;

pest()->use(HasExtensions::class);

beforeEach(function (): void {
    $this->setUpExtensions();
    $this->read = fn (string $package, ?int $administration = null): mixed => $this->through($package, $this->bram, ReadNote::class, ['id' => $administration === $this->b->id ? $this->noteOfB->id : $this->noteOfA->id], $administration);
    $this->rename = fn (string $package, mixed $who = null): mixed => $this->through($package, $who ?? $this->bram, RenameNote::class, ['id' => $this->noteOfA->id, 'body' => 'from the shop'], reason: 'Invented reason');
    $this->enroll($this->b, $this->bram, Role::Bookkeeper);
});

it('refuses an extension that is not installed or not on (SEC-5)', function (string $package): void {
    expect($this->refusal(fn () => ($this->read)($package))->refusal)->toBe(Refused::FORBIDDEN)
        ->and($this->logged()->last()->extension)->toBe($package);
})->with(['openbalans/example-bank', 'acme/unknown', 'acme/example-broken']);

it('lets an extension that is on do what it declared, and nothing more (SEC-5)', function (): void {
    $this->turnOn(self::BANK);

    expect(($this->read)(self::BANK))->toEqual(new NoteOutput($this->noteOfA->id, 'from A'))
        ->and($this->through(self::BANK, $this->bram, CreateNote::class, ['body' => 'proposal']))->toBeInstanceOf(NoteOutput::class)
        ->and($this->refusal(fn (): mixed => $this->through(self::BANK, $this->bram, DeleteNote::class, ['id' => $this->noteOfA->id]))->refusal)->toBe(Refused::NEEDS_CONFIRMATION)
        ->and($this->refusal(fn () => ($this->rename)(self::BANK))->refusal)->toBe(Refused::FORBIDDEN)
        ->and($this->logged()->pluck('extension')->unique()->all())->toBe([self::BANK]);
});

it('works only in the administrations it was turned on for (DATA-1)', function (): void {
    $this->turnOn(self::BANK, ['administrations' => [['administration' => $this->b->id]]]);

    expect(($this->read)(self::BANK, $this->b->id)->body)->toBe('from B')
        ->and($this->refusal(fn () => ($this->read)(self::BANK))->refusal)->toBe(Refused::FORBIDDEN);

    $this->turnOn(self::BANK);
    expect(($this->read)(self::BANK)->body)->toBe('from A');
});

it('never gives more than the person behind it may do (ADR-0007)', function (): void {
    $this->turnOn(self::SHOP);

    expect(($this->rename)(self::SHOP)->body)->toBe('from the shop')
        ->and($this->refusal(fn () => ($this->rename)(self::SHOP, $this->cas))->refusal)->toBe(Refused::FORBIDDEN);
});

it('never lets AI through an extension get further than proposing (AI-1)', function (): void {
    $this->turnOn(self::SHOP);
    $this->grant(...Permission::cases());
    $ai = new Requester(RequesterKind::Ai, 'assistant', new Requester(RequesterKind::User, (string) $this->bram->id), extension: self::SHOP);
    $rename = fn (): mixed => app(Entrance::class)->enter(
        EntryPoint::Mcp, $ai, $this->a->id, fn (): mixed => app(Runner::class)->run(RenameNote::class, ['id' => $this->noteOfA->id, 'body' => 'x'], 'Invented reason'),
    );

    expect($this->refusal($rename)->refusal)->toBe(Refused::NEEDS_CONFIRMATION);
});

it('never changes people, rights or other extensions (SEC-5)', function (): void {
    $this->turnOn(self::BANK);
    $requester = new Requester(RequesterKind::User, (string) $this->eva->id, extension: self::BANK);
    $outside = fn (string $action, array $input): mixed => $this->askOutside($requester, $action, $input);

    expect($this->refusal(fn () => $this->through(self::BANK, $this->anna, ChangeRole::class, ['user' => $this->cas->id, 'role' => 'viewer']))->refusal)->toBe(Refused::FORBIDDEN)
        ->and($this->refusal(fn (): mixed => $outside(ListUsers::class, []))->refusal)->toBe(Refused::FORBIDDEN)
        ->and($this->refusal(fn (): mixed => $outside(DisableExtension::class, ['package' => self::SHOP]))->refusal)->toBe(Refused::FORBIDDEN)
        ->and($this->ask($this->anna, ChangeRole::class, ['user' => $this->cas->id, 'role' => 'viewer']))->toBeInstanceOf(MemberOutput::class);
});

it('stops at once when it is turned off, or when what was approved is less than it asks now', function (): void {
    $this->turnOn(self::SHOP);
    DB::table('extensions')->update(['capabilities' => 'read']);

    expect($this->refusal(fn () => ($this->rename)(self::SHOP))->refusal)->toBe(Refused::FORBIDDEN)
        ->and(($this->read)(self::SHOP)->body)->toBe('from A');

    $this->askOutside($this->eva, DisableExtension::class, ['package' => self::SHOP]);
    expect($this->refusal(fn () => ($this->read)(self::SHOP))->refusal)->toBe(Refused::FORBIDDEN);
});

it('leaves no confirmation to a person on the screen through an extension, which asks itself (MCP-3, ADR-0017)', function (): void {
    $this->turnOn(self::BANK);

    expect($this->refusal(fn (): mixed => $this->through(self::BANK, $this->bram, DeleteNote::class, ['id' => $this->noteOfA->id]))->refusal)->toBe(Refused::NEEDS_CONFIRMATION)
        ->and($this->ask($this->bram, DeleteNote::class, ['id' => $this->noteOfA->id]))->toBeInstanceOf(NoteOutput::class);
});

it('carries the extension to a job (QUE-2)', function (): void {
    $requester = new Requester(RequesterKind::User, '5', extension: self::BANK);
    $payload = app(Entrance::class)->enter(EntryPoint::Screen, $requester, $this->a->id, fn (): string => app(JobContext::class)->capture());

    $seen = app(JobContext::class)->during($payload, fn (): array => [app(Trace::class)->requester(), app(Trace::class)->extension()]);

    expect($seen)->toBe(['user:5', self::BANK])->and(app(Trace::class)->extension())->toBeNull();
});

it('reads the extension back from text, and refuses one it cannot', function (): void {
    expect(Requester::parse('user:5', null, self::BANK))->toEqual(new Requester(RequesterKind::User, '5', extension: self::BANK))
        ->and(Requester::parse('user:5', null, 'no package'))->toBeNull()
        ->and(fn (): Requester => new Requester(RequesterKind::User, '5', extension: 'Acme/Shop'))->toThrow(InvalidArgumentException::class)
        ->and(fn (): Requester => new Requester(RequesterKind::User, '5', extension: 'acme/'.str_repeat('a', 100)))->toThrow(InvalidArgumentException::class)
        ->and(fn (): Requester => new Requester(RequesterKind::Ai, 'a', new Requester(RequesterKind::User, '5', extension: self::BANK)))->toThrow(InvalidArgumentException::class);
});
