<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Entries;

use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Ledger\Actions\Entries\DraftEntryInput;
use Openbalans\Core\Ledger\Actions\Entries\LineInput;
use Openbalans\Core\Ledger\Actions\LedgerRefusal;
use Openbalans\Core\Ledger\Models\JournalEntry;

use function array_filter;
use function array_map;
use function hash;
use function json_encode;
use function preg_match;
use function strtolower;

/** What caused an entry. The same source gives one entry, also when it is offered again (LED-9). */
final readonly class EntrySource
{
    /** A manual entry is its own source, because two equal ones may both be meant. */
    private const string MANUAL = 'manual';

    private function __construct(private DraftEntryInput $input, private string $uuid) {}

    public static function of(DraftEntryInput $input, string $uuid): self
    {
        $fields = array_filter([
            'sourceType' => self::problem($input->sourceType, $input->sourceId ?? $input->sourceVersion ?? $input->sourcePart, '/^(?!manual$)[a-z][a-z0-9._-]*$/D'),
            'sourceId' => self::problem($input->sourceId, $input->sourceType ?? $input->sourceVersion ?? $input->sourcePart),
            'sourceVersion' => self::problem($input->sourceVersion),
            'sourcePart' => self::problem($input->sourcePart),
            'ruleCode' => self::problem($input->ruleCode, $input->ruleVersion),
            'ruleVersion' => self::problem($input->ruleVersion, $input->ruleCode),
        ]);

        return $fields === [] ? new self($input, $uuid) : throw new Refused(Refused::INVALID_INPUT, $fields);
    }

    public function existing(): ?JournalEntry
    {
        $entry = $this->input->sourceType === null ? null : JournalEntry::query()->with(JournalEntry::DETAILS)->where($this->key())->first();

        if ($entry instanceof JournalEntry && $entry->source_hash !== $this->hash()) {
            throw LedgerRefusal::of(LedgerRefusal::SOURCE_CONTENT_DIFFERS, 'sourceId');
        }

        return $entry;
    }

    /** @return array<string, string|null> */
    public function attributes(): array
    {
        return [...$this->key(), 'source_hash' => $this->hash(), 'rule_code' => $this->input->ruleCode, 'rule_version' => $this->input->ruleVersion];
    }

    /** @return array<string, string> */
    private function key(): array
    {
        return [
            'source_type' => $this->input->sourceType ?? self::MANUAL,
            'source_id' => $this->input->sourceId ?? $this->uuid,
            'source_version' => $this->input->sourceVersion ?? '1',
            'source_part' => $this->input->sourcePart ?? '1',
        ];
    }

    /** Of what was offered, so it still matches after somebody changed the draft. */
    private function hash(): string
    {
        $input = $this->input;

        return hash('sha256', json_encode([
            strtolower($input->journal), $input->entryDate, $input->documentDate, $input->description, $input->ruleCode, $input->ruleVersion,
            array_map(fn (LineInput $line): array => [
                strtolower($line->account), $line->kind->value, $line->amount, $line->currency, $line->baseAmount,
                $line->rate === null ? null : ExactRate::of($line->rate), $line->rateBasis?->value, $line->rateDate, $line->rateSource, $line->description,
            ], $input->lines),
        ], JSON_THROW_ON_ERROR));
    }

    /** Printable ASCII without spaces, so every database compares it the same way (DB-1). */
    private static function problem(?string $value, ?string $requiredBy = null, string $pattern = '/^[\x21-\x7E]+$/D'): ?string
    {
        return match (true) {
            $value === null => $requiredBy === null ? null : 'required',
            default => preg_match($pattern, $value) === 1 ? null : 'invalid',
        };
    }
}
