<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Core\Actions\Entrance;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Extensions\ExtensionServiceProvider;
use Openbalans\Core\Trace;
use Tests\Support\Extensions\HasExtensions;

pest()->use(HasExtensions::class);

const READER = 'openbalans/example-reader';

beforeEach(function (): void {
    $this->setUpExtensions();
    app()->register(ExtensionServiceProvider::class, force: true);
    $this->act = fn (string $as, array $input): mixed => $this->get('/extensions/openbalans--example-reader/act?'.http_build_query([
        'as' => $as, 'user' => $this->bram->id, 'administration' => $this->a->id, 'input' => $input,
    ]));
});

it('is not there while the extension is off', function (): void {
    ($this->act)('read', ['id' => $this->noteOfA->id])->assertNotFound();

    expect($this->logged())->toHaveCount(0);
});

it('acts through the extension, so a plain requester gets no more than it declared (SEC-5, ARC-1)', function (): void {
    $this->turnOn(READER);

    ($this->act)('read', ['id' => $this->noteOfA->id])->assertOk()->assertJson(['output' => ['body' => 'from A']]);
    ($this->act)('propose', ['body' => 'proposal'])->assertOk()->assertExactJson(['refusal' => 'forbidden']);
    ($this->act)('post', ['id' => $this->noteOfA->id, 'body' => 'x'])->assertOk()->assertExactJson(['refusal' => 'forbidden']);

    expect($this->logged()->pluck('extension')->unique()->all())->toBe([READER])
        ->and(DB::table('notes')->where('body', 'proposal')->exists())->toBeFalse();
});

it('keeps the extension of the trace, and refuses another', function (): void {
    app(Trace::class)->set(null, null, extension: READER);
    $seen = app(Entrance::class)->enter(EntryPoint::Screen, new Requester(RequesterKind::User, '5'), $this->a->id, fn (): ?string => app(Trace::class)->extension());

    expect($seen)->toBe(READER)
        ->and(fn (): mixed => app(Entrance::class)->enter(EntryPoint::Screen, new Requester(RequesterKind::User, '5', extension: self::BANK), $this->a->id, fn (): null => null))
        ->toThrow(InvalidArgumentException::class);
});
