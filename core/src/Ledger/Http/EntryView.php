<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Http;

use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Contracts\Money\Currency;
use Openbalans\Core\Contracts\Money\Decimal;
use Openbalans\Core\Ledger\Actions\Entries\EntryOutput;
use Openbalans\Core\Ledger\Actions\Entries\EntryStatus;
use Openbalans\Core\Ledger\Actions\Entries\LineOutput;
use Openbalans\Core\Ledger\Actions\LedgerRefusal;
use Openbalans\Core\Ledger\Entries\BalanceRules;

use function array_filter;
use function array_map;
use function array_values;
use function count;
use function explode;

/**
 * What the detail of an entry shows, worked out from the output of the actions only. It explains; posting stays the judge.
 *
 * @phpstan-type Foreign array{amount: string|null, currency: string, exponent: int, rate: string|null, basis: string|null, rateDate: string|null, rateSource: string|null}
 * @phpstan-type Line array{code: string, name: string, debit: string|null, credit: string|null, description: string|null, foreign: Foreign|null}
 * @phpstan-type Part array{name: string, amount: string}
 * @phpstan-type Who array{kind: string, name: string|null}
 * @phpstan-type Imbalance array{refusal: string, debit?: string, credit?: string, difference?: string, higher?: string, currency?: string, exponent?: int}
 */
final readonly class EntryView
{
    /**
     * @param  'draft'|'proposal'|'final'  $state
     * @param  string  $total  the debit side in the base currency, in its minor units
     * @param  string  $currency  the base currency, which the amounts are in
     * @param  list<Line>  $lines  with the amounts in the base currency
     * @param  list<Part>  $parts  the other side of the counter accounts, in plain words
     * @param  list<Part>  $counter  the side with the fewest lines, such as the payable of a purchase
     * @param  Imbalance|null  $imbalance  why it cannot be posted as it is
     */
    public function __construct(
        public EntryOutput $entry,
        public string $state,
        public string $journal,
        public string $total,
        public string $credit,
        public string $currency,
        public int $exponent,
        public array $lines,
        public array $parts,
        public array $counter,
        public ?array $imbalance,
    ) {}

    /**
     * @param  array<string, array{code: string, name: string}>  $accounts  by id
     * @param  array<string, string>  $journals  names by id
     */
    public static function of(EntryOutput $entry, array $accounts, array $journals, Currency $base): self
    {
        $lines = array_map(fn (LineOutput $line): array => [
            'code' => $line->accountCode,
            'name' => $accounts[$line->account]['name'] ?? $line->accountCode,
            'debit' => $line->baseAmount > 0 ? (string) $line->baseAmount : null,
            'credit' => $line->baseAmount < 0 ? (string) Decimal::of($line->baseAmount)->times(Decimal::of(-1)) : null,
            'description' => $line->description,
            'foreign' => self::foreign($line, $base),
        ], $entry->lines);
        $debits = self::side($lines, 'debit');
        $credits = self::side($lines, 'credit');
        // The side with one line is mostly what the entry is about: what is still to pay, or what came into the bank.
        [$parts, $counter] = match (true) {
            $debits === [] || $credits === [] => [[...$debits, ...$credits], []],
            count($debits) < count($credits) => [$credits, $debits],
            default => [$debits, $credits],
        };

        return new self(
            $entry, self::state($entry->status, $entry->origin->proposedBy), $journals[$entry->journal] ?? '',
            self::sum($debits), self::sum($credits), $base->code, $base->minorUnitDigits, $lines, $parts, $counter, self::imbalance($entry->lines, $base),
        );
    }

    /** @return 'draft'|'proposal'|'final' as the list and the detail show it (UX-4) */
    public static function state(EntryStatus $status, ?string $proposedBy): string
    {
        return match (true) {
            $status === EntryStatus::Final => 'final',
            $proposedBy !== null => 'proposal',
            default => 'draft',
        };
    }

    /**
     * Who asked, by kind, and the name of a person only while they are a member (AUD-1).
     *
     * @param  array<int, string>  $members  names by user
     * @return Who
     */
    public static function who(?string $requester, array $members): array
    {
        [$kind, $id] = [...explode(':', (string) $requester, 2), ''];
        $kind = RequesterKind::tryFrom($kind);

        return [
            'kind' => $kind instanceof RequesterKind ? $kind->value : 'unknown',
            'name' => $kind === RequesterKind::User ? $members[(int) $id] ?? null : null,
        ];
    }

    /**
     * The amount in its own currency and the rate, which posting binds too, so the page has to show them (AI-1).
     *
     * @return Foreign|null
     */
    private static function foreign(LineOutput $line, Currency $base): ?array
    {
        // A line with only a base amount, such as a revaluation, can still carry a rate, and then binds it too.
        return $line->currency === $base->code || (! $line->kind->hasAmount() && $line->rate === null) ? null : [
            'amount' => $line->kind->hasAmount() ? (string) Decimal::of($line->amount)->times(Decimal::of($line->amount < 0 ? -1 : 1)) : null,
            'currency' => $line->currency, 'exponent' => $line->currencyExponent,
            'rate' => $line->rate, 'basis' => $line->rateBasis?->value, 'rateDate' => $line->rateDate, 'rateSource' => $line->rateSource,
        ];
    }

    /**
     * @param  list<Line>  $lines
     * @param  'debit'|'credit'  $side
     * @return list<Part>
     */
    private static function side(array $lines, string $side): array
    {
        $parts = array_map(fn (array $line): ?array => $line[$side] === null ? null : ['name' => $line['name'], 'amount' => $line[$side]], $lines);

        return array_values(array_filter($parts));
    }

    /** @param  list<Part>  $parts */
    private static function sum(array $parts): string
    {
        $total = Decimal::of(0);

        foreach ($parts as $part) {
            $total = $total->plus(Decimal::of($part['amount']));
        }

        return (string) $total;
    }

    /**
     * By the rules of posting, so both say the same (LED-1). Out of balance, per currency in its own amounts and then in euro.
     *
     * @param  list<LineOutput>  $lines
     * @return Imbalance|null
     */
    private static function imbalance(array $lines, Currency $base): ?array
    {
        $refusal = BalanceRules::refusal(array_map(fn (LineOutput $line): array => [
            'currency' => $line->currency, 'amount' => $line->amount, 'base' => $line->baseAmount, 'account' => $line->accountCode,
        ], $lines));

        if ($refusal !== LedgerRefusal::ENTRY_NOT_BALANCED) {
            return $refusal === null ? null : ['refusal' => $refusal];
        }

        $groups = [];

        foreach ($lines as $line) {
            $groups[$line->currency][] = $line;
        }

        // Posting found a difference, so one of the groups has one.
        $differences = array_filter(array_map(fn (array $group): ?array => self::difference(array_map(fn (LineOutput $line): int => $line->amount, $group), $group[0]->currency, $group[0]->currencyExponent)
            ?? self::difference(array_map(fn (LineOutput $line): int => $line->baseAmount, $group), $base->code, $base->minorUnitDigits), $groups));

        return reset($differences) ?: ['refusal' => $refusal];
    }

    /**
     * @param  list<int>  $amounts
     * @return Imbalance|null
     */
    private static function difference(array $amounts, string $currency, int $exponent): ?array
    {
        $debit = Decimal::of(0);
        $credit = Decimal::of(0);

        foreach ($amounts as $amount) {
            if ($amount > 0) {
                $debit = $debit->plus(Decimal::of($amount));
            } else {
                $credit = $credit->plus(Decimal::of($amount)->times(Decimal::of(-1)));
            }
        }

        $order = $debit->compareTo($credit);

        if ($order === 0) {
            return null;
        }

        $difference = $order > 0 ? $debit->plus($credit->times(Decimal::of(-1))) : $credit->plus($debit->times(Decimal::of(-1)));

        return [
            'refusal' => LedgerRefusal::ENTRY_NOT_BALANCED, 'debit' => (string) $debit, 'credit' => (string) $credit, 'difference' => (string) $difference,
            'higher' => $order > 0 ? 'debit' : 'credit', 'currency' => $currency, 'exponent' => $exponent,
        ];
    }
}
