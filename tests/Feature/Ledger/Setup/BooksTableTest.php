<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Openbalans\Core\Administrations\WriteAccess;
use Openbalans\Core\Ledger\Actions\Accounts\AccountType;
use Openbalans\Core\Ledger\Actions\Accounts\BlockAccount;
use Openbalans\Core\Ledger\Actions\Accounts\NormalSide;
use Openbalans\Core\Ledger\Actions\Journals\BlockJournal;
use Openbalans\Core\Ledger\Models\Account;
use Openbalans\Core\Ledger\Models\Journal;
use Openbalans\Core\Ledger\Models\Period;
use Tests\Support\Ledger\KeepsBooks;

pest()->use(KeepsBooks::class);

beforeEach(fn () => $this->setUpBooks());

it('reads the same types from every database (DB-1)', function (): void {
    $account = $this->account();
    $journal = $this->journal(['code' => 'BNK', 'type' => 'bank', 'account' => $account->id, 'currency' => 'EUR']);
    $this->year('2026-01-01', '2026-01-31');
    $this->ask($this->bram, BlockJournal::class, ['journal' => $journal->id]);
    $this->ask($this->bram, BlockAccount::class, ['account' => $account->id]);

    [$account, $journal, $period] = $this->in($this->a, fn (): array => [Account::query()->sole(), Journal::query()->sole(), Period::query()->sole()]);

    expect([$account->type, $account->normal_side])->toBe([AccountType::Asset, NormalSide::Debit])
        ->and([$account->blocked_at, $journal->blocked_at])->each->toBeInstanceOf(CarbonImmutable::class)
        ->and([$journal->offset_account_id, $period->number, $period->starts_on])->toBe([$account->id, 1, '2026-01-01']);
});

it('compares codes exactly on every database (DB-1)', function (string $table): void {
    $row = fn (string $code): array => [
        'administration_id' => $this->a->id, 'uuid' => Str::uuid()->toString(), 'code' => $code, 'name' => 'X', 'type' => 'x', ...($table === 'accounts' ? ['normal_side' => 'x'] : []),
    ];
    // Around the actions, which make capitals and refuse accents.
    DB::table($table)->insert(array_map($row, ['VRE', 'vre', "VR\u{C9}", 'V-RE']));

    expect(DB::table($table)->where('code', 'vre')->pluck('code')->all())->toBe(['vre'])
        ->and(fn () => DB::transaction(fn (): bool => DB::table($table)->insert($row('VRE'))))->toThrow(UniqueConstraintViolationException::class);
})->with(['accounts', 'journals']);

it('gives a new account, journal and year a uuid, and keeps one that was given', function (): void {
    $given = Str::uuid7()->toString();

    // Directly, because no action passes a uuid of its own.
    [$made, $kept] = $this->in($this->a, fn (): array => app(WriteAccess::class)->during(true, fn (): array => [
        Account::query()->create(['code' => 'X1', 'name' => 'X', 'type' => AccountType::Asset, 'normal_side' => NormalSide::Debit]),
        Account::query()->create(['uuid' => $given, 'code' => 'X2', 'name' => 'X', 'type' => AccountType::Asset, 'normal_side' => NormalSide::Debit]),
    ]));

    expect(Str::isUuid($made->uuid, 7))->toBeTrue()->and($made->getKey())->toBeInt()->and($kept->uuid)->toBe($given)
        ->and(Str::isUuid($this->journal()->id, 7))->toBeTrue()->and(Str::isUuid($this->year('2026-01-01', '2026-12-31')->id, 7))->toBeTrue();
});
