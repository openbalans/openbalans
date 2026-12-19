<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Assert;

/** Writes ledger rows past every application rule, so that only the database can refuse them. */
final class LedgerRows
{
    private static int $number = 0;

    public static function driver(): string
    {
        return DB::connection()->getDriverName();
    }

    public static function isMySql(): bool
    {
        return in_array(self::driver(), ['mysql', 'mariadb'], true);
    }

    /** The id of the first, second, ... administration of this test. */
    public static function administration(int $number = 1): int
    {
        $id = DB::table('administrations')->where('name', "Administration {$number}")->value('id');

        return is_numeric($id) ? (int) $id : DB::table('administrations')->insertGetId(['name' => "Administration {$number}"]);
    }

    /** One fiscal year per administration is enough here: its dates are a rule of the core. */
    public static function fiscalYear(?int $administration = null): int
    {
        $administration ??= self::administration();
        $id = DB::table('fiscal_years')->where('administration_id', $administration)->value('id');

        return is_numeric($id) ? (int) $id : DB::table('fiscal_years')->insertGetId([
            'administration_id' => $administration, 'uuid' => Str::uuid()->toString(), 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31',
        ]);
    }

    public static function otherFiscalYear(): int
    {
        return DB::table('fiscal_years')->insertGetId([
            'administration_id' => self::administration(), 'uuid' => Str::uuid()->toString(), 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31',
        ]);
    }

    /** @param array<string, mixed> $values */
    public static function period(array $values = [], ?string $connection = null): int
    {
        $administration = $values['administration_id'] ?? self::administration();

        return DB::connection($connection)->table('periods')->insertGetId([
            'administration_id' => $administration,
            'fiscal_year_id' => $values['fiscal_year_id'] ?? self::fiscalYear($administration),
            'number' => ++self::$number % 30_000,
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-01-31',
            ...$values,
        ]);
    }

    /** @param array<string, mixed> $values */
    public static function february(array $values = []): int
    {
        return self::period(['starts_on' => '2026-02-01', 'ends_on' => '2026-02-28', ...$values]);
    }

    /**
     * @param  list<array{int, string, int}>  $lines  amount, currency and base amount
     * @param  array<string, mixed>  $values
     */
    public static function draft(int $period, array $lines = [[12100, 'EUR', 12100], [-12100, 'EUR', -12100]], array $values = [], ?string $connection = null): int
    {
        $administration = $values['administration_id'] ?? self::administration();
        $entry = DB::connection($connection)->table('journal_entries')->insertGetId([
            'administration_id' => $administration,
            'period_id' => $period,
            'entry_date' => '2026-01-15',
            'description' => 'Invoice 1',
            'status' => 'draft',
            ...$values,
        ]);

        DB::connection($connection)->table('journal_lines')->insert(array_map(
            fn (array $line): array => self::line($entry, $line, ['administration_id' => $administration]),
            $lines,
        ));

        return $entry;
    }

    public static function final(int $period): int
    {
        $entry = self::draft($period);
        self::finalize($entry);

        return $entry;
    }

    /**
     * @param  array{int, string, int}  $line
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function line(int $entry, array $line = [100, 'EUR', 100], array $values = []): array
    {
        return [
            'administration_id' => $values['administration_id'] ?? self::administration(),
            'journal_entry_id' => $entry,
            'amount' => $line[0],
            'currency' => $line[1],
            'base_amount' => $line[2],
            ...$values,
        ];
    }

    /** @param array<string, mixed> $values */
    public static function finalize(int $entry, array $values = [], ?string $connection = null): int
    {
        return DB::connection($connection)->table('journal_entries')->where('id', $entry)
            ->update(['status' => 'final', 'finalized_at' => '2026-02-01 12:00:00', ...$values]);
    }

    public static function status(int $entry): mixed
    {
        return DB::table('journal_entries')->where('id', $entry)->value('status');
    }

    public static function firstLine(int $entry): int
    {
        $id = DB::table('journal_lines')->where('journal_entry_id', $entry)->min('id');
        Assert::assertIsNumeric($id);

        return (int) $id;
    }

    /**
     * Asserts that the database refuses the attempt for this reason, a regular expression, and that nothing changed.
     *
     * @param  array<string, string>  $reasons  other reasons by driver, for a database that has its own check earlier
     */
    public static function assertRefused(Closure $attempt, string $reason, array $reasons = []): void
    {
        $before = self::everything();

        try {
            $attempt();
        } catch (QueryException $exception) {
            // The message of the QueryException also holds the query itself, so look at the one from the database.
            $message = (string) $exception->getPrevious()?->getMessage();
            Assert::assertMatchesRegularExpression('/'.($reasons[self::driver()] ?? $reason).'/', $message);
            Assert::assertEquals($before, self::everything());

            return;
        }

        Assert::fail('The database accepted what it should refuse.');
    }

    /** @return array<string, array<int, mixed>> */
    private static function everything(): array
    {
        return array_map(
            fn (string $table): array => DB::table($table)->orderBy('id')->get()->all(),
            ['periods' => 'periods', 'entries' => 'journal_entries', 'lines' => 'journal_lines'],
        );
    }
}
