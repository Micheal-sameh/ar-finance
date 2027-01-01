<?php

namespace App\Services;

use App\DTOs\CreateJournalEntryData;
use App\DTOs\JournalLineData;
use App\Enums\JournalSourceType;
use App\Exceptions\JournalReversalException;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Repositories\Contracts\JournalRepositoryInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Corrects posted manual entries without editing them: a reversal is a new
 * entry with the sides swapped, linked back to the original through
 * source_type "reversal" and source_id.
 */
class JournalCorrectionService
{
    public function __construct(
        private readonly JournalRepositoryInterface $journals,
        private readonly JournalService $ledger,
    ) {}

    /**
     * @throws JournalReversalException
     */
    public function reverse(JournalEntry $entry, string $date, int $createdBy): JournalEntry
    {
        return DB::transaction(function () use ($entry, $date, $createdBy) {
            $entry->lockAndRefresh();

            if ($problem = $this->reversalProblem($entry)) {
                throw $problem;
            }

            return $this->ledger->postJournalEntry(new CreateJournalEntryData(
                date: $date,
                description: Str::limit("Reversal of #{$entry->id}: {$entry->description}", 252),
                reference: $entry->reference,
                sourceType: JournalSourceType::Reversal,
                sourceId: $entry->id,
                createdBy: $createdBy,
                lines: $entry->lines()->orderBy('id')->get()->map(fn (JournalLine $line) => new JournalLineData(
                    accountId: $line->account_id,
                    debit: (float) $line->credit,
                    credit: (float) $line->debit,
                    costCenterId: $line->cost_center_id,
                    description: $line->description,
                    currency: $line->currency,
                    exchangeRate: $line->exchange_rate === null ? null : (float) $line->exchange_rate,
                    foreignAmount: $line->foreign_amount === null ? null : (float) $line->foreign_amount,
                ))->all(),
            ));
        });
    }

    /**
     * What the entry page needs to link and offer corrections.
     *
     * @return array{is_manual: bool, reversal_of_id: ?int, reversed_by_id: ?int, blocked_reason: ?string}
     */
    public function state(JournalEntry $entry): array
    {
        $isManual = $this->isUserEntry($entry);
        $reversedById = $this->reversalOf($entry)?->id;

        return [
            'is_manual' => $isManual,
            'reversal_of_id' => $entry->source_type === JournalSourceType::Reversal ? (int) $entry->source_id : null,
            'reversed_by_id' => $reversedById,
            'blocked_reason' => $isManual && $reversedById === null ? $this->reversalProblem($entry)?->getMessage() : null,
        ];
    }

    /**
     * The New Entry form filled with a manual entry's lines. The form takes
     * amounts in the account's currency, so a line whose account has since
     * changed currency keeps its account but not its amount.
     *
     * @return array{entry_id: int, description: string, reference: string, receipt_number: string, has_blank_amounts: bool, lines: array<int, array<string, mixed>>}
     *
     * @throws ModelNotFoundException
     * @throws JournalReversalException
     */
    public function copyOf(int $entryId, string $baseCurrency): array
    {
        $entry = $this->journals->find($entryId)
            ?? throw (new ModelNotFoundException)->setModel(JournalEntry::class, $entryId);

        if (! $this->isUserEntry($entry)) {
            throw JournalReversalException::notManual();
        }

        $hasBlankAmounts = false;

        $lines = $entry->lines->sortBy('id')->values()->map(function (JournalLine $line) use ($baseCurrency, &$hasBlankAmounts) {
            $sameCurrency = ($line->currency ?? $baseCurrency) === $line->account->currency;
            $hasBlankAmounts = $hasBlankAmounts || ! $sameCurrency;
            $amount = fn (string $side): string => $sameCurrency && (float) $line->{$side} > 0
                ? ($line->currency === null ? $line->{$side} : $line->foreign_amount)
                : '';

            return [
                'account_id' => $line->account_id,
                'debit' => $amount('debit'),
                'credit' => $amount('credit'),
                'cost_center_id' => $line->cost_center_id,
                'description' => $line->description ?? '',
                'exchange_rate' => $sameCurrency && $line->currency !== null ? (string) (float) $line->exchange_rate : null,
            ];
        })->all();

        return [
            'entry_id' => $entry->id,
            'description' => $entry->description,
            'reference' => $entry->reference ?? '',
            'receipt_number' => '',
            'has_blank_amounts' => $hasBlankAmounts,
            'lines' => $lines,
        ];
    }

    /**
     * Entries a person wrote: typed, imported, or posted from their own
     * recurring template. Others belong to a source document.
     */
    private function isUserEntry(JournalEntry $entry): bool
    {
        return in_array($entry->source_type, [JournalSourceType::Manual, JournalSourceType::Recurring], true);
    }

    private function reversalProblem(JournalEntry $entry): ?JournalReversalException
    {
        if (! $this->isUserEntry($entry)) {
            return JournalReversalException::notManual();
        }

        if ($reversal = $this->reversalOf($entry)) {
            return JournalReversalException::alreadyReversed($reversal->id);
        }

        return $this->journals->hasBankMatchedLines($entry->id) ? JournalReversalException::bankMatched() : null;
    }

    private function reversalOf(JournalEntry $entry): ?JournalEntry
    {
        return $this->journals->entriesForSource(JournalSourceType::Reversal->value, $entry->id)->first();
    }
}
