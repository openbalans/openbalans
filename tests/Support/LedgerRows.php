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
            'administration_id' => $administration, 'uuid' => Str::uuid()->toString(), 'number_prefix' => '2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31',
        ]);
    }

    public static function otherFiscalYear(): int
    {
        return DB::table('fiscal_years')->insertGetId([
            'administration_id' => self::administration(), 'uuid' => Str::uuid()->toString(), 'number_prefix' => '2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31',
        ]);
    }

    /** @param array<string, mixed> $values */
    public static function journal(?int $administration = null, string $code = 'MEM', array $values = []): int
    {
        return self::firstOrInsert('journals', $administration, $code, ['name' => 'Invented', 'type' => 'general', ...$values]);
    }

    /** With an RGS code, because a final entry needs one. */
    public static function account(?int $administration = null, string $code = '4500'): int
    {
        $administration ??= self::administration();
        $isNew = DB::table('accounts')->where('administration_id', $administration)->where('code', $code)->doesntExist();
        $id = self::firstOrInsert('accounts', $administration, $code, ['name' => 'Invented', 'type' => 'expense', 'normal_side' => 'debit']);

        if ($isNew) {
            DB::table('account_rgs_mappings')->insert(['administration_id' => $administration, 'account_id' => $id, 'rgs_version' => '3.9', 'rgs_code' => 'WBedKanOka']);
        }

        return $id;
    }

    public static function firstPeriod(int $administration): int
    {
        return (int) DB::table('periods')->where('administration_id', $administration)->min('id');
    }

    /** @param array<string, mixed> $values */
    private static function firstOrInsert(string $table, ?int $administration, string $code, array $values): int
    {
        $key = ['administration_id' => $administration ?? self::administration(), 'code' => $code];
        $id = DB::table($table)->where($key)->value('id');

        return is_numeric($id) ? (int) $id : DB::table($table)->insertGetId([...$key, 'uuid' => Str::uuid()->toString(), ...$values]);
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
        $row = self::entry($administration, ['period_id' => $period, ...$values]);
        $rows = array_map(fn (array $line): array => self::line(0, $line, ['administration_id' => $administration]), $lines);
        $entry = DB::connection($connection)->table('journal_entries')->insertGetId($row);
        DB::connection($connection)->table('journal_lines')->insert(array_map(fn (array $line): array => [...$line, 'journal_entry_id' => $entry], $rows));

        return $entry;
    }

    /**
     * A draft without lines, as a row.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function entry(int $administration, array $values = []): array
    {
        $period = $values['period_id'] ?? self::firstPeriod($administration);

        return [
            'administration_id' => $administration,
            'uuid' => Str::uuid()->toString(),
            'journal_id' => $values['journal_id'] ?? self::journal($administration),
            'fiscal_year_id' => DB::table('periods')->where('id', $period)->value('fiscal_year_id') ?? 0,
            'period_id' => $period,
            'status' => 'draft',
            'kind' => 'ordinary',
            'entry_date' => '2026-01-15',
            'description' => 'Invoice 1',
            'source_type' => 'test',
            'source_id' => (string) ++self::$number,
            'source_version' => '1',
            'source_part' => '1',
            'source_hash' => str_repeat('0', 64),
            'created_by' => 'user:1',
            'channel' => 'screen',
            ...$values,
        ];
    }

    /** @return array<string, mixed> */
    public static function series(int $administration): array
    {
        return ['administration_id' => $administration, 'journal_id' => self::journal($administration), 'fiscal_year_id' => self::fiscalYear($administration), 'last_number' => 1];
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
        $administration = $values['administration_id'] ?? self::administration();
        $isForeign = $line[1] !== 'EUR' && $line[0] !== 0;

        return [
            'administration_id' => $administration,
            'journal_entry_id' => $entry,
            'line_no' => ++self::$number,
            'line_kind' => $line[0] === 0 ? 'exchange_difference' : 'ordinary',
            'account_id' => $values['account_id'] ?? self::account($administration),
            'currency_exponent' => 2,
            'rate' => $isForeign ? '1.07' : null,
            'rate_basis' => $isForeign ? 'foreign_per_base' : null,
            'rate_date' => $isForeign ? '2026-01-15' : null,
            'rate_source' => $isForeign ? 'test' : null,
            'amount' => $line[0],
            'currency' => $line[1],
            'base_amount' => $line[2],
            ...$values,
        ];
    }

    /** A line of one euro cent, as columns and values for a statement that the query builder does not have. */
    public static function lineSql(int|string $entry): string
    {
        $values = [self::administration(), $entry, 990, "'ordinary'", self::account(), 1, "'EUR'", 2, 1];

        return '(administration_id, journal_entry_id, line_no, line_kind, account_id, amount, currency, currency_exponent, base_amount) values ('.implode(', ', $values).')';
    }

    /** @param array<string, mixed> $values */
    public static function finalize(int $entry, array $values = [], ?string $connection = null): int
    {
        return DB::connection($connection)->table('journal_entries')->where('id', $entry)->update([...self::finalValues($entry), ...$values]);
    }

    /** @return array<string, mixed> with the next number of its journal and year */
    public static function finalValues(int $entry): array
    {
        $series = DB::table('journal_entries')->where('id', $entry)->first(['journal_id', 'fiscal_year_id']);
        $last = $series === null ? 0 : DB::table('journal_entries')->where((array) $series)->max('number');

        return ['status' => 'final', 'posted_at' => '2026-02-01 12:00:00', 'approved_by' => 'user:2', 'number' => (is_numeric($last) ? (int) $last : 0) + 1];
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
            Assert::assertEquals($before, self::everything($before));

            return;
        }

        Assert::fail('The database accepted what it should refuse.');
    }

    /**
     * The attempt may add an account, journal or year that it needs, so of those only the rows from before count.
     *
     * @param  array<string, array<int, mixed>>|null  $before
     * @return array<string, array<int, mixed>>
     */
    private static function everything(?array $before = null): array
    {
        $books = array_fill_keys(['accounts', 'account_rgs_mappings', 'journals', 'fiscal_years'], true);
        $rows = [];

        foreach ([...array_keys($books), 'periods', 'journal_entries', 'journal_lines', 'journal_sequences'] as $table) {
            $found = DB::table($table)->orderBy('id')->get()->keyBy('id');
            $rows[$table] = ($before !== null && isset($books[$table]) ? $found->intersectByKeys($before[$table]) : $found)->all();
        }

        return $rows;
    }
}
