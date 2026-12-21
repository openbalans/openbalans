<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Core\Ledger\Actions\Accounts\BlockAccount;
use Openbalans\Core\Ledger\Actions\Accounts\RemoveRgsCode;
use Openbalans\Core\Ledger\Actions\Entries\DraftEntry;
use Openbalans\Core\Ledger\Actions\Entries\PostEntry;
use Openbalans\Core\Ledger\Actions\Journals\BlockJournal;
use Openbalans\Core\Ledger\Actions\SetUpLedger;
use Openbalans\Core\Models\LoggedAction;
use Symfony\Component\Process\Process;
use Tests\Support\Ledger\RunsTogether;

pest()->use(RunsTogether::class);

beforeEach(function (): void {
    $this->setUpTogether();
    $this->perform(SetUpLedger::class, ['legalForm' => 'sole_trader', 'startsOn' => '2026-01-01', 'endsOn' => '2026-12-31']);
    $this->id = fn (string $table, string $code): string => (string) DB::table($table)->where('code', $code)->value('uuid');
    $this->input = function (int $credit = -100, array $values = []): array {
        $line = fn (string $code, int $amount): array => ['account' => ($this->id)('accounts', $code), 'amount' => $amount, 'baseAmount' => $amount, 'currency' => 'EUR'];

        return ['journal' => ($this->id)('journals', 'MEM'), 'entryDate' => '2026-01-15', 'description' => 'Papier', 'lines' => [$line('4500', 100), $line('1600', $credit)], ...$values];
    };
    // What a person sends after seeing a new draft.
    $this->toPost = function (int $credit = -100): array {
        $draft = $this->perform(DraftEntry::class, ($this->input)($credit));

        return ['entry' => $draft->id, 'seen' => $draft->fingerprint];
    };
});

it('gives fifty simultaneous postings fifty consecutive numbers, with failures in between (LED-7)', function (): void {
    // Ten processes with five good entries each, and a wrong one in the middle.
    $work = array_map(fn (int $process): array => array_map(fn (int $credit): string => implode(':', ($this->toPost)($credit)), [-100, -100, -99, -100, -100, -100]), range(1, 10));
    $start = sys_get_temp_dir().'/openbalans-start-'.bin2hex(random_bytes(8));
    $processes = array_map(function (array $entries) use ($start): Process {
        $process = new Process([PHP_BINARY, base_path('tests/Support/Ledger/post-entries.php'), $start, $this->administration->id, $this->anna->id, ...$entries], env: $this->databaseOfProcess, timeout: 100);
        $process->start();

        return $process;
    }, $work);

    array_map(fn (Process $process): bool => $process->waitUntil(fn (string $type, string $output): bool => str_contains($output, 'ready')), $processes);
    touch($start);
    array_map(fn (Process $process): int => $process->wait(), $processes);
    unlink($start);

    $lines = array_merge(...array_map(fn (Process $process): array => array_slice(explode("\n", trim($process->getOutput().$process->getErrorOutput())), 1), $processes));
    sort($lines);
    $numbers = array_map(fn (int $number): string => sprintf('2026-MEM-%05d', $number), range(1, 50));

    expect($lines)->toBe([...$numbers, ...array_fill(0, 10, 'entry_not_balanced')])
        ->and(DB::table('journal_entries')->whereNotNull('number')->orderBy('number')->pluck('number')->map(fn (mixed $number): int => (int) $number)->all())->toBe(range(1, 50))
        ->and((int) DB::table('journal_sequences')->value('last_number'))->toBe(50);
});

it('makes one entry of a source that arrives twice at the same time (LED-9)', function (): void {
    $input = ($this->input)(values: ['sourceType' => 'bank', 'sourceId' => '7']);
    LoggedAction::creating(fn () => $this->startOther(DraftEntry::class, $input));
    $this->perform(DraftEntry::class, $input);

    expect($this->answerOfOther())->toBe("waiting\nsucceeded")
        ->and(DB::table('journal_entries')->count())->toBe(1)
        ->and(DB::table('journal_lines')->count())->toBe(2);
});

// One test per direction, because migrating for each case takes minutes on MySQL.
it('refuses to post when the books changed at the same time (LED-2)', function (): void {
    $cases = [
        [BlockAccount::class, ['account' => ($this->id)('accounts', '4500')], 'account_blocked', fn () => DB::table('accounts')->update(['blocked_at' => null])],
        [BlockJournal::class, ['journal' => ($this->id)('journals', 'MEM')], 'journal_blocked', fn () => DB::table('journals')->update(['blocked_at' => null])],
        [RemoveRgsCode::class, ['account' => ($this->id)('accounts', '4500'), 'version' => '3.9'], 'account_without_rgs_code', fn (): null => null],
    ];
    $entry = ($this->toPost)();

    foreach ($cases as [$action, $input, $refusal, $undo]) {
        $isFirst = true;
        LoggedAction::creating(function () use ($entry, &$isFirst): void {
            if ($isFirst) {
                $isFirst = false;
                $this->startOther(PostEntry::class, $entry);
            }
        });
        $this->perform($action, $input);

        expect([$action, $this->answerOfOther()])->toBe([$action, "waiting\n{$refusal}"])
            ->and(DB::table('journal_entries')->where('status', 'final')->count())->toBe(0);
        LoggedAction::flushEventListeners();
        $undo();
    }
});

it('changes the books only after a posting that came first (LED-2)', function (): void {
    $cases = [
        [RemoveRgsCode::class, ['account' => ($this->id)('accounts', '4500'), 'version' => '3.9'], 'rgs_code_in_use'],
        [BlockAccount::class, ['account' => ($this->id)('accounts', '4500')], 'succeeded'],
    ];

    foreach ($cases as [$action, $input, $answer]) {
        $entry = ($this->toPost)();
        LoggedAction::creating(fn () => $this->startOther($action, $input));
        $this->perform(PostEntry::class, $entry);

        expect([$action, $this->answerOfOther()])->toBe([$action, "waiting\n{$answer}"])
            ->and(DB::table('journal_entries')->where('uuid', $entry['entry'])->value('status'))->toBe('final');
        LoggedAction::flushEventListeners();
    }
    expect(DB::table('account_rgs_mappings')->count())->toBe(50);
});
