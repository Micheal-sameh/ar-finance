<?php

namespace App\Repositories\Contracts;

use App\Models\JournalEntry;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface JournalRepositoryInterface
{
    public function paginate(array $filters = [], int $perPage = 25): LengthAwarePaginator;

    public function find(int $id): ?JournalEntry;

    /** True if a bank transaction has claimed any of the entry's lines. */
    public function hasBankMatchedLines(int $entryId): bool;

    /**
     * Create the entry and its lines as one write.
     *
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function create(array $attributes, array $lines): JournalEntry;

    /**
     * All posted journal lines in a date range, with account eager-loaded.
     * Single query — callers (Trial Balance, GL) group in PHP, never loop-query.
     * $withEntryDate also loads each line's journal entry date, for callers
     * that fetch one wide range and split it into periods in PHP.
     */
    public function postedLinesWithAccounts(?string $from = null, ?string $to = null, bool $withEntryDate = false): Collection;

    /**
     * Posted journal lines in a date range, summed in SQL per account and
     * cost center. Each returned JournalLine carries the group's total
     * debit/credit plus its account and cost center, so it drops into the
     * same grouping/summing code as postedLinesWithAccounts() — use this
     * whenever individual lines and entry dates aren't needed.
     */
    public function postedTotalsWithAccounts(?string $from = null, ?string $to = null): Collection;

    /**
     * $costCenterFilter narrows to one center's lines when an int, to
     * lines with no center at all when 'unassigned', or applies no filter
     * when null.
     */
    public function postedLinesForAccount(int $accountId, ?string $from = null, ?string $to = null, int|string|null $costCenterFilter = null): Collection;

    /**
     * True if a posted entry already exists for this source within the
     * date range — the guard against double-posting a period (monthly
     * depreciation, payroll runs, ...).
     */
    public function existsForSourceInDateRange(string $sourceType, int $sourceId, string $from, string $to): bool;

    /**
     * All posted entries for a given source, for history/schedule
     * displays (e.g. which months a fixed asset has been depreciated).
     */
    public function entriesForSource(string $sourceType, int $sourceId): Collection;
}
