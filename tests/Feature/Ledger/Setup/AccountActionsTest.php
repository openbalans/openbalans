<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Core\Administrations\CurrentAdministration;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Ledger\Actions\Accounts\AccountList;
use Openbalans\Core\Ledger\Actions\Accounts\AccountOutput;
use Openbalans\Core\Ledger\Actions\Accounts\AccountType;
use Openbalans\Core\Ledger\Actions\Accounts\BlockAccount;
use Openbalans\Core\Ledger\Actions\Accounts\CreateAccount;
use Openbalans\Core\Ledger\Actions\Accounts\ListAccounts;
use Openbalans\Core\Ledger\Actions\Accounts\MapAccountToRgs;
use Openbalans\Core\Ledger\Actions\Accounts\NormalSide;
use Openbalans\Core\Ledger\Actions\Accounts\RemoveRgsCode;
use Openbalans\Core\Ledger\Actions\Accounts\RgsCodeOutput;
use Openbalans\Core\Ledger\Actions\Accounts\UnblockAccount;
use Openbalans\Core\Ledger\Actions\Accounts\UpdateAccount;
use Openbalans\Core\Ledger\Actions\Journals\BlockJournal;
use Openbalans\Core\Ledger\Actions\LedgerRefusal;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\Ledger\KeepsBooks;

pest()->use(KeepsBooks::class);

beforeEach(fn () => $this->setUpBooks());

it('behaves the same through every entry point (ARC-2)', function (): void {
    $bank = $this->account();
    app(CurrentAdministration::class)->set($this->a->id);
    $output = fn (string $code, string $name, bool $isBlocked = false, array $rgsCodes = []): AccountOutput => new AccountOutput(
        $bank->id, $code, $name, AccountType::Asset, true, NormalSide::Debit, $isBlocked, $rgsCodes,
    );

    SameEverywhere::prove(ListAccounts::class, [], new AccountList([$output('1100', 'Bank')]));
    SameEverywhere::prove(CreateAccount::class, [...self::BANK, 'code' => '1000', 'name' => 'Kas'], $output('1000', 'Kas'), generated: ['id']);
    SameEverywhere::prove(UpdateAccount::class, ['account' => $bank->id, ...self::BANK, 'name' => 'Betaalrekening'], $output('1100', 'Betaalrekening'));
    SameEverywhere::prove(BlockAccount::class, ['account' => $bank->id], $output('1100', 'Bank', isBlocked: true));
    SameEverywhere::prove(
        MapAccountToRgs::class, ['account' => $bank->id, 'version' => '3.9', 'code' => 'BLimBanRba'],
        $output('1100', 'Bank', rgsCodes: [new RgsCodeOutput('3.9', 'BLimBanRba')]),
    );
    SameEverywhere::prove(CreateAccount::class, self::BANK, new Refused(LedgerRefusal::CODE_TAKEN, ['code' => LedgerRefusal::CODE_TAKEN]));
    SameEverywhere::prove(UnblockAccount::class, ['account' => $bank->id], $output('1100', 'Bank'));
});

it('removes an RGS code the same way through every entry point (ARC-2)', function (): void {
    $bank = $this->account();
    $this->ask($this->bram, MapAccountToRgs::class, ['account' => $bank->id, 'version' => '3.9', 'code' => 'BLimBanRba']);
    app(CurrentAdministration::class)->set($this->a->id);

    SameEverywhere::prove(RemoveRgsCode::class, ['account' => $bank->id, 'version' => '3.9'], $bank);
});

it('creates an account and logs it (AUD-1)', function (): void {
    $account = $this->account(['code' => 'bank-1.a', 'name' => 'Spaarrekening']);

    expect($account->code)->toBe('BANK-1.A')
        ->and($this->lastLogged())->toBe(['accounts.create', 'account', $account->id, [
            'code' => ['old' => null, 'new' => 'BANK-1.A'], 'name' => ['old' => null, 'new' => 'Spaarrekening'],
            'type' => ['old' => null, 'new' => 'asset'], 'normal_side' => ['old' => null, 'new' => 'debit'],
        ]])
        ->and((array) DB::table('accounts')->first(['uuid', 'code', 'name', 'type', 'normal_side', 'blocked_at']))->toBe([
            'uuid' => $account->id, 'code' => 'BANK-1.A', 'name' => 'Spaarrekening', 'type' => 'asset', 'normal_side' => 'debit', 'blocked_at' => null,
        ]);
});

it('lets the type decide between the balance sheet and profit and loss, whatever the normal side is', function (string $type, bool $isBalanceSheet): void {
    foreach (['debit', 'credit'] as $side) {
        $account = $this->account(['code' => $side, 'type' => $type, 'normalSide' => $side]);

        expect([$account->isBalanceSheet, $account->normalSide->value])->toBe([$isBalanceSheet, $side]);
    }
})->with([['asset', true], ['liability', true], ['equity', true], ['revenue', false], ['expense', false]]);

it('compares codes the same way on every database', function (): void {
    $this->account(['code' => 'VRK']);
    $this->account(['code' => '0100']);

    expect($this->refusedWith(CreateAccount::class, [...self::BANK, 'code' => 'vrk']))->toBe([LedgerRefusal::CODE_TAKEN, ['code' => LedgerRefusal::CODE_TAKEN]])
        ->and($this->refusedWith(CreateAccount::class, [...self::BANK, 'code' => ' 0100 ']))->toBe([LedgerRefusal::CODE_TAKEN, ['code' => LedgerRefusal::CODE_TAKEN]])
        ->and($this->account(['code' => '100'])->code)->toBe('100')
        ->and($this->account(['code' => 'V-RK'])->code)->toBe('V-RK');
});

it('takes a code of at most 35 plain characters', function (string $code, string $problem): void {
    expect($this->account(['code' => str_repeat('9', 35)])->code)->toHaveLength(35)
        ->and($this->refusedWith(CreateAccount::class, [...self::BANK, 'code' => $code]))->toBe([Refused::INVALID_INPUT, ['code' => $problem]]);
})->with([
    'too long' => [str_repeat('1', 36), 'too_long'],
    'space inside' => ['11 00', 'invalid'],
    'accent' => ['caf'."\u{E9}", 'invalid'],
    'starts with a dash' => ['-1', 'invalid'],
    'other sign' => ['1/2', 'invalid'],
]);

it('lists accounts by code, with lower numbers first', function (): void {
    foreach (['1000', '200', 'A', '1000.2', '1000.10'] as $code) {
        $this->account(['code' => $code]);
    }
    $accounts = $this->ask($this->dina, ListAccounts::class)->accounts;

    expect(array_column($accounts, 'code'))->toBe(['200', '1000', '1000.2', '1000.10', 'A'])
        ->and(array_is_list($accounts))->toBeTrue()
        ->and($this->lastLogged())->toBe(['accounts.list', 'administration', (string) $this->a->id, null]);
});

it('changes everything of an account, and logs only what changed', function (): void {
    $account = $this->account();
    $changed = $this->ask($this->bram, UpdateAccount::class, ['account' => strtoupper($account->id), 'code' => 'x1', 'name' => 'Lening', 'type' => 'liability', 'normalSide' => 'credit']);

    expect([$changed->id, $changed->code, $changed->name, $changed->type, $changed->normalSide])->toBe([$account->id, 'X1', 'Lening', AccountType::Liability, NormalSide::Credit])
        ->and($this->lastLogged())->toBe(['accounts.update', 'account', $account->id, [
            'code' => ['old' => '1100', 'new' => 'X1'], 'name' => ['old' => 'Bank', 'new' => 'Lening'],
            'type' => ['old' => 'asset', 'new' => 'liability'], 'normal_side' => ['old' => 'debit', 'new' => 'credit'],
        ]]);

    $this->ask($this->bram, UpdateAccount::class, ['account' => $account->id, 'code' => 'X1', 'name' => 'Krediet', 'type' => 'liability', 'normalSide' => 'credit']);

    expect($this->lastLogged()[3])->toBe(['name' => ['old' => 'Lening', 'new' => 'Krediet']])
        ->and(DB::table('accounts')->value('name'))->toBe('Krediet');
});

it('refuses a code that another account has', function (): void {
    $this->account();
    $cash = $this->account(['code' => '1000']);

    expect($this->refusedWith(UpdateAccount::class, ['account' => $cash->id, ...self::BANK]))->toBe([LedgerRefusal::CODE_TAKEN, ['code' => LedgerRefusal::CODE_TAKEN]])
        ->and($this->refusedWith(UpdateAccount::class, ['account' => $cash->id, ...self::BANK, 'code' => '?']))->toBe([Refused::INVALID_INPUT, ['code' => 'invalid']]);
});

it('blocks an account once, and keeps the first moment', function (): void {
    $account = $this->account();
    $this->travelTo('2026-12-19 12:00:00');
    $blocked = $this->ask($this->bram, BlockAccount::class, ['account' => $account->id]);

    expect([$account->isBlocked, $blocked->isBlocked])->toBe([false, true])
        ->and($this->lastLogged())->toBe(['accounts.block', 'account', $account->id, ['blocked' => ['old' => false, 'new' => true]]]);

    $this->travelTo('2026-12-20 12:00:00');
    $this->ask($this->bram, BlockAccount::class, ['account' => $account->id]);

    expect($this->lastLogged()[3])->toBe(['blocked' => ['old' => true, 'new' => true]])
        ->and((string) DB::table('accounts')->value('blocked_at'))->toStartWith('2026-12-19 12:00:00');
});

it('unblocks an account', function (): void {
    $account = $this->account();
    $this->ask($this->bram, BlockAccount::class, ['account' => $account->id]);

    expect($this->ask($this->bram, UnblockAccount::class, ['account' => $account->id])->isBlocked)->toBeFalse()
        ->and($this->lastLogged())->toBe(['accounts.unblock', 'account', $account->id, ['blocked' => ['old' => true, 'new' => false]]])
        ->and(DB::table('accounts')->value('blocked_at'))->toBeNull();
});

it('keeps an account with an open journal open', function (): void {
    $account = $this->account();
    $journal = $this->journal(['code' => 'BNK', 'type' => 'bank', 'account' => $account->id, 'currency' => 'EUR']);

    expect($this->refusedWith(BlockAccount::class, ['account' => $account->id]))->toBe([LedgerRefusal::ACCOUNT_HAS_JOURNAL, ['account' => LedgerRefusal::ACCOUNT_HAS_JOURNAL]]);

    $this->ask($this->bram, BlockJournal::class, ['journal' => $journal->id]);
    expect($this->ask($this->bram, BlockAccount::class, ['account' => $account->id])->isBlocked)->toBeTrue();
});

it('counts the length of a name as the strictest database does', function (string $name, bool $fits): void {
    $fits
        ? expect($this->account(['name' => $name])->name)->toBe($name)->and(DB::table('accounts')->value('name'))->toBe($name)
        : expect($this->refusedWith(CreateAccount::class, [...self::BANK, 'name' => $name]))->toBe([Refused::INVALID_INPUT, ['name' => 'too_long']]);
})->with([
    '255 letters' => [str_repeat('é', 255), true],
    '256 letters' => [str_repeat('é', 256), false],
    '127 emoji and a letter' => [str_repeat('😀', 127).'a', true],
    '128 emoji' => [str_repeat('😀', 128), false],
]);

it('takes only an RGS code of the same side of the books', function (string $type, string $fits, string $other): void {
    $account = $this->account(['type' => $type]);
    $map = fn (string $code): array => ['account' => $account->id, 'version' => '3.9', 'code' => $code];

    expect($this->refusedWith(MapAccountToRgs::class, $map($other)))->toBe([LedgerRefusal::RGS_CODE_DOES_NOT_FIT_TYPE, ['code' => LedgerRefusal::RGS_CODE_DOES_NOT_FIT_TYPE]])
        ->and($this->ask($this->bram, MapAccountToRgs::class, $map($fits))->rgsCodes)->toEqual([new RgsCodeOutput('3.9', $fits)]);
})->with([
    ['asset', 'BLimBanRba', 'WBedKanOka'], ['liability', 'BLimBanRba', 'WBedKanOka'], ['equity', 'BLimBanRba', 'WBedKanOka'],
    ['revenue', 'WBedKanOka', 'BLimBanRba'], ['expense', 'WBedKanOka', 'BLimBanRba'],
]);

it('stays on the balance sheet, or off it, while an RGS code of any version says so', function (): void {
    $account = $this->account();
    $this->ask($this->bram, MapAccountToRgs::class, ['account' => $account->id, 'version' => '3.8', 'code' => 'BLimBanRba']);
    $update = fn (string $type): array => ['account' => $account->id, ...self::BANK, 'type' => $type];

    expect($this->refusedWith(UpdateAccount::class, $update('expense')))->toBe([LedgerRefusal::TYPE_DOES_NOT_FIT_RGS_CODE, ['type' => LedgerRefusal::TYPE_DOES_NOT_FIT_RGS_CODE]])
        ->and($this->ask($this->bram, UpdateAccount::class, $update('equity'))->type)->toBe(AccountType::Equity);

    $costs = $this->account(['code' => '4500', 'type' => 'expense']);
    $this->ask($this->bram, MapAccountToRgs::class, ['account' => $costs->id, 'version' => '3.9', 'code' => 'WBedKanOka']);
    $update = fn (string $type): array => ['account' => $costs->id, ...self::BANK, 'code' => '4500', 'type' => $type];

    expect($this->refusedWith(UpdateAccount::class, $update('asset'))[0])->toBe(LedgerRefusal::TYPE_DOES_NOT_FIT_RGS_CODE)
        ->and($this->ask($this->bram, UpdateAccount::class, $update('revenue'))->type)->toBe(AccountType::Revenue);
});

it('stays on the balance sheet while it has a journal, open or blocked', function (bool $isBlocked): void {
    $account = $this->account();
    $journal = $this->journal(['code' => 'BNK', 'type' => 'bank', 'account' => $account->id, 'currency' => 'EUR']);
    if ($isBlocked) {
        $this->ask($this->bram, BlockJournal::class, ['journal' => $journal->id]);
    }
    $update = fn (string $type): array => ['account' => $account->id, ...self::BANK, 'type' => $type];

    expect($this->refusedWith(UpdateAccount::class, $update('revenue')))->toBe([LedgerRefusal::TYPE_DOES_NOT_FIT_JOURNAL, ['type' => LedgerRefusal::TYPE_DOES_NOT_FIT_JOURNAL]])
        ->and($this->ask($this->bram, UpdateAccount::class, $update('liability'))->type)->toBe(AccountType::Liability);
})->with([false, true]);

it('removes the RGS code of one version, after which the account can move', function (): void {
    $account = $this->account();
    foreach (['3.8' => 'BLimBanBan', '3.9' => 'BLimBanRba'] as $version => $code) {
        $this->ask($this->bram, MapAccountToRgs::class, ['account' => $account->id, 'version' => $version, 'code' => $code]);
    }
    $remove = fn (string $version): array => ['account' => $account->id, 'version' => $version];

    expect($this->ask($this->bram, RemoveRgsCode::class, $remove('3.9'))->rgsCodes)->toEqual([new RgsCodeOutput('3.8', 'BLimBanBan')])
        ->and($this->lastLogged())->toBe(['accounts.remove_rgs_code', 'account', $account->id, ['rgs_3.9' => ['old' => 'BLimBanRba', 'new' => null]]])
        ->and($this->refusedWith(RemoveRgsCode::class, $remove('3.9')))->toBe([Refused::NOT_FOUND, []])
        ->and($this->ask($this->bram, RemoveRgsCode::class, $remove('3.8'))->rgsCodes)->toBe([])
        ->and($this->ask($this->bram, UpdateAccount::class, ['account' => $account->id, ...self::BANK, 'type' => 'expense'])->type)->toBe(AccountType::Expense);
});

it('maps an account to one RGS code per version', function (): void {
    $account = $this->account();
    $map = fn (string $version, string $code): AccountOutput => $this->ask($this->bram, MapAccountToRgs::class, ['account' => $account->id, 'version' => $version, 'code' => $code]);

    $map('3.10', 'BLimBanRba');
    $map('3.9', 'BLimKasKas');
    expect($this->lastLogged())->toBe(['accounts.map_to_rgs', 'account', $account->id, ['rgs_3.9' => ['old' => null, 'new' => 'BLimKasKas']]]);
    $output = $map('3.9', 'BLimBanRba');

    expect($this->lastLogged()[3])->toBe(['rgs_3.9' => ['old' => 'BLimKasKas', 'new' => 'BLimBanRba']])
        ->and($output->rgsCodes)->toEqual([new RgsCodeOutput('3.9', 'BLimBanRba'), new RgsCodeOutput('3.10', 'BLimBanRba')])
        ->and($this->ask($this->bram, ListAccounts::class)->accounts[0]->rgsCodes)->toEqual($output->rgsCodes);
});

it('lets several accounts share an RGS code', function (): void {
    foreach (['1100', '1110'] as $code) {
        $this->ask($this->bram, MapAccountToRgs::class, ['account' => $this->account(['code' => $code])->id, 'version' => '3.9', 'code' => 'BLimBanRba']);
    }

    expect(DB::table('account_rgs_mappings')->where('rgs_code', 'BLimBanRba')->count())->toBe(2);
});

it('checks the form of an RGS code and version', function (string $version, string $code, array $fields): void {
    expect($this->refusedWith(MapAccountToRgs::class, ['account' => $this->account()->id, 'version' => $version, 'code' => $code]))->toBe([Refused::INVALID_INPUT, $fields]);
})->with([
    'other first letter' => ['3.9', 'XLimBanRba', ['code' => 'invalid']],
    'lowercase' => ['3.9', 'blimbanrba', ['code' => 'invalid']],
    'half a group' => ['3.9', 'BLimBa', ['code' => 'invalid']],
    'two groups' => ['3.9', 'BLimBan', ['code' => 'invalid']],
    'only the first letter' => ['3.9', 'B', ['code' => 'invalid']],
    'five groups' => ['3.9', 'BLimBanRbaBegBeg', ['code' => 'too_long']],
    'number instead of a code' => ['3.9', '506005', ['code' => 'invalid']],
    'version in words' => ['newer', 'BLimBanRba', ['version' => 'invalid']],
    'both' => ['3', 'x', ['version' => 'invalid', 'code' => 'invalid']],
]);

it('lets only a bookkeeper and an owner change accounts (API-2)', function (): void {
    $account = $this->account();

    foreach ([CreateAccount::class => self::BANK, UpdateAccount::class => ['account' => $account->id, ...self::BANK], BlockAccount::class => ['account' => $account->id], UnblockAccount::class => ['account' => $account->id],
        RemoveRgsCode::class => ['account' => $account->id, 'version' => '3.9'],
        MapAccountToRgs::class => ['account' => $account->id, 'version' => '3.9', 'code' => 'BLimBanRba']] as $action => $input) {
        expect($this->refusal(fn () => $this->ask($this->cas, $action, $input))->refusal)->toBe(Refused::FORBIDDEN);
    }
    expect($this->ask($this->cas, ListAccounts::class)->accounts)->toHaveCount(1);
});
