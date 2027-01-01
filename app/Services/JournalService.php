<?php

namespace App\Services;

use App\DTOs\CreateJournalEntryData;
use App\DTOs\JournalLineData;
use App\Enums\AccountType;
use App\Enums\CostCenterType;
use App\Enums\JournalSourceType;
use App\Exceptions\JournalImportException;
use App\Exceptions\NonPostableAccountException;
use App\Exceptions\PeriodLockedException;
use App\Exceptions\UnbalancedJournalEntryException;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\JournalEntry;
use App\Models\Tenant;
use App\Repositories\Contracts\AccountRepositoryInterface;
use App\Repositories\Contracts\CostCenterRepositoryInterface;
use App\Repositories\Contracts\JournalRepositoryInterface;
use App\Support\TenantContext;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The single writer of the general ledger. Every module that posts money
 * (invoices, expenses, payroll, manual entries, ...) must go through
 * postJournalEntry() so the GL never diverges from module data.
 */
class JournalService
{
    public function __construct(
        private readonly JournalRepositoryInterface $journals,
        private readonly AccountRepositoryInterface $accounts,
        private readonly CostCenterRepositoryInterface $costCenters,
        private readonly PeriodLockService $periodLock,
    ) {}

    /**
     * Validates manual journal entries parsed from an uploaded spreadsheet
     * (one row per line; rows sharing an "entry" key form one entry) and
     * returns them ready to post. Nothing is written; a single bad row
     * fails the whole file.
     *
     * @param  array<int, array{row: int, entry: string, date: string, description: string, reference: ?string, account_code: string, debit: float, credit: float, cost_center: ?string, line_description: ?string}>  $rows
     * @return CreateJournalEntryData[]
     *
     * @throws JournalImportException
     */
    public function prepareImport(array $rows, int $createdBy): array
    {
        $tenantId = app(TenantContext::class)->id();

        if ($tenantId === null) {
            throw new JournalImportException(['Switch into a single tenant before importing journal entries.']);
        }

        $groups = [];

        foreach ($rows as $row) {
            $groups[$row['entry']][] = $row;
        }

        $accountsByCode = $this->accounts->filtered()->where('tenant_id', $tenantId)->keyBy(fn (Account $account) => mb_strtolower($account->code));
        $parentIds = $accountsByCode->pluck('parent_id')->filter()->unique()->all();
        $centersByName = $this->costCenters->allIncludingInactive()->where('tenant_id', $tenantId)->keyBy(fn (CostCenter $center) => mb_strtolower($center->name));

        $errors = [];
        $entries = [];
        $baseCurrency = Tenant::query()->find($tenantId)?->base_currency ?? 'EGP';

        foreach ($groups as $key => $lines) {
            $entryErrors = $this->validateImportedEntry((string) $key, $lines, $accountsByCode, $parentIds, $centersByName, $baseCurrency);

            try {
                $this->periodLock->assertOpen($tenantId, $lines[0]['date']);
            } catch (PeriodLockedException $e) {
                $entryErrors[] = "Entry \"{$key}\" (row {$lines[0]['row']}): {$e->getMessage()}";
            }

            if ($entryErrors !== []) {
                array_push($errors, ...$entryErrors);

                continue;
            }

            $entry = $this->importedEntryData($lines, $accountsByCode, $centersByName, $createdBy, $baseCurrency);

            [$totalDebit, $totalCredit] = $this->totals($entry);

            if (! $this->isBalanced($totalDebit, $totalCredit)) {
                $errors[] = "Entry \"{$key}\" (row {$lines[0]['row']}): debits ({$totalDebit}) and credits ({$totalCredit}) do not balance.";

                continue;
            }

            $entries[] = $entry;
        }

        if ($errors !== []) {
            throw new JournalImportException($errors);
        }

        return $entries;
    }

    /**
     * Posts prepared entries in ONE transaction (all or nothing), calling
     * $onProgress with the number posted so far after each entry.
     *
     * @param  CreateJournalEntryData[]  $entries
     * @param  (callable(int): void)|null  $onProgress
     * @return int number of entries posted
     *
     * @throws JournalImportException
     */
    public function postImport(array $entries, ?callable $onProgress = null): int
    {
        try {
            return DB::transaction(function () use ($entries, $onProgress) {
                foreach (array_values($entries) as $index => $entry) {
                    $this->postJournalEntry($entry);

                    if ($onProgress !== null) {
                        $onProgress($index + 1);
                    }
                }

                return count($entries);
            });
        } catch (UnbalancedJournalEntryException|NonPostableAccountException|PeriodLockedException $e) {
            throw new JournalImportException([$e->getMessage()]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @param  Collection<string, Account>  $accountsByCode
     * @param  array<int, int>  $parentIds
     * @param  Collection<string, CostCenter>  $centersByName
     * @return string[]
     */
    private function validateImportedEntry(string $key, array $lines, Collection $accountsByCode, array $parentIds, Collection $centersByName, string $baseCurrency): array
    {
        $errors = [];
        $first = $lines[0];

        if (count($lines) < 2) {
            $errors[] = "Entry \"{$key}\" (row {$first['row']}): a journal entry needs at least 2 lines.";
        }

        foreach ($lines as $line) {
            foreach (['date', 'description', 'reference'] as $field) {
                if ($line[$field] !== $first[$field]) {
                    $errors[] = "Row {$line['row']}: {$field} differs from the other rows of entry \"{$key}\".";
                }
            }

            $account = $accountsByCode->get(mb_strtolower($line['account_code']));

            if (! $account) {
                $errors[] = "Row {$line['row']}: account \"{$line['account_code']}\" was not found.";

                continue;
            }

            if (! $account->is_active) {
                $errors[] = "Row {$line['row']}: account {$account->code} is inactive.";
            } elseif (in_array($account->id, $parentIds, true)) {
                $errors[] = "Row {$line['row']}: account {$account->code} is a parent account and cannot be posted to.";
            }

            if ($account->currency !== $baseCurrency && ($line['exchange_rate'] ?? 0) <= 0) {
                $errors[] = "Row {$line['row']}: account {$account->code} is in {$account->currency}, so the exchange_rate column is required.";
            }

            if ($line['cost_center'] === null) {
                $errors[] = "Row {$line['row']}: a cost center is required.";

                continue;
            }

            $center = $centersByName->get(mb_strtolower($line['cost_center']));

            if (! $center || ! $center->is_active) {
                $errors[] = "Row {$line['row']}: cost center \"{$line['cost_center']}\" was not found or is inactive.";

                continue;
            }

            $requiredType = match ($account->type) {
                AccountType::Revenue => CostCenterType::Profit,
                AccountType::Expense => CostCenterType::Cost,
                default => null,
            };

            if ($requiredType !== null && $center->type !== $requiredType) {
                $errors[] = "Row {$line['row']}: ".($requiredType === CostCenterType::Profit
                    ? 'revenue accounts require a profit center.'
                    : 'cost accounts require a cost center.');
            }
        }

        return $errors;
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @param  Collection<string, Account>  $accountsByCode
     * @param  Collection<string, CostCenter>  $centersByName
     */
    private function importedEntryData(array $lines, Collection $accountsByCode, Collection $centersByName, int $createdBy, string $baseCurrency): CreateJournalEntryData
    {
        $first = $lines[0];

        return new CreateJournalEntryData(
            date: $first['date'],
            description: $first['description'],
            reference: $first['reference'],
            sourceType: JournalSourceType::Manual,
            sourceId: null,
            createdBy: $createdBy,
            lines: array_map(function (array $line) use ($accountsByCode, $centersByName, $baseCurrency) {
                $account = $accountsByCode->get(mb_strtolower($line['account_code']));
                $costCenterId = $centersByName->get(mb_strtolower($line['cost_center']))->id;

                return $account->currency === $baseCurrency
                    ? new JournalLineData($account->id, $line['debit'], $line['credit'], $costCenterId, $line['line_description'])
                    : JournalLineData::foreign($account->id, $line['debit'], $line['credit'], $account->currency, $line['exchange_rate'], $costCenterId, $line['line_description']);
            }, $lines),
        );
    }

    /**
     * Validate and post a balanced journal entry in one DB transaction.
     *
     * @throws UnbalancedJournalEntryException
     * @throws NonPostableAccountException
     * @throws PeriodLockedException when the date is on or before the service's lock date
     */
    public function postJournalEntry(CreateJournalEntryData $data): JournalEntry
    {
        $this->periodLock->assertOpen(app(TenantContext::class)->id(), $data->date);
        $this->assertBalanced($data);
        $this->assertPostable($data);

        return DB::transaction(function () use ($data) {
            $entry = $this->journals->create(
                attributes: [
                    'tenant_id' => app(TenantContext::class)->id(),
                    'date' => $data->date,
                    'description' => $data->description,
                    'reference' => $data->reference,
                    'receipt_number' => $data->receiptNumber,
                    'source_type' => $data->sourceType,
                    'source_id' => $data->sourceId,
                    'created_by' => $data->createdBy,
                    'posted_at' => now(),
                ],
                lines: array_map(fn ($line) => [
                    'account_id' => $line->accountId,
                    'debit' => $line->debit,
                    'credit' => $line->credit,
                    'currency' => $line->currency,
                    'exchange_rate' => $line->exchangeRate,
                    'foreign_amount' => $line->foreignAmount,
                    'cost_center_id' => $line->costCenterId,
                    'description' => $line->description,
                ], $data->lines),
            );

            Log::info('Journal entry posted', [
                'journal_entry_id' => $entry->id,
                'source_type' => $data->sourceType->value,
                'source_id' => $data->sourceId,
            ]);

            return $entry;
        });
    }

    /**
     * @throws UnbalancedJournalEntryException
     */
    public function assertBalanced(CreateJournalEntryData $data): void
    {
        [$totalDebit, $totalCredit] = $this->totals($data);

        if (! $this->isBalanced($totalDebit, $totalCredit)) {
            throw UnbalancedJournalEntryException::forTotals($totalDebit, $totalCredit);
        }
    }

    /**
     * A parent account (one with child accounts) is a label for grouping
     * its children on reports — it never carries its own balance, so no
     * journal line may post to it.
     *
     * @throws NonPostableAccountException
     */
    public function assertPostable(CreateJournalEntryData $data): void
    {
        $accountIds = array_unique(array_map(fn ($line) => $line->accountId, $data->lines));

        $parentAccount = Account::query()
            ->whereIn('id', $accountIds)
            ->whereHas('children')
            ->first();

        if ($parentAccount) {
            throw NonPostableAccountException::hasChildren($parentAccount->code);
        }
    }

    public function isBalanced(float $totalDebit, float $totalCredit): bool
    {
        return abs(round($totalDebit - $totalCredit, 2)) < 0.005;
    }

    /**
     * @return array{0: float, 1: float} [totalDebit, totalCredit]
     */
    public function totals(CreateJournalEntryData $data): array
    {
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($data->lines as $line) {
            $totalDebit += $line->debit;
            $totalCredit += $line->credit;
        }

        return [round($totalDebit, 2), round($totalCredit, 2)];
    }

    public function find(int $id): ?JournalEntry
    {
        return $this->journals->find($id);
    }

    public function paginate(array $filters = [], int $perPage = 25)
    {
        return $this->journals->paginate($filters, $perPage);
    }

    /**
     * True if a posted entry already exists for this source in the date
     * range — the guard against double-posting a period.
     */
    public function existsForSourceInDateRange(JournalSourceType $sourceType, int $sourceId, Carbon $from, Carbon $to): bool
    {
        return $this->journals->existsForSourceInDateRange($sourceType->value, $sourceId, $from->toDateString(), $to->toDateString());
    }

    /**
     * @return Collection<int, JournalEntry>
     */
    public function entriesForSource(JournalSourceType $sourceType, int $sourceId): Collection
    {
        return $this->journals->entriesForSource($sourceType->value, $sourceId);
    }
}
