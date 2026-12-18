<?php

namespace App\Services;

use App\DTOs\CreateJournalEntryData;
use App\Enums\JournalImportStatus;
use App\Exceptions\JournalImportException;
use App\Jobs\ImportJournalEntriesJob;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\JournalImport;
use App\Repositories\Contracts\AccountRepositoryInterface;
use App\Repositories\Contracts\CostCenterRepositoryInterface;
use App\Repositories\Contracts\JournalImportRepositoryInterface;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * The upload -> preview -> save flow of the journal spreadsheet import.
 * Upload validates the whole file and stores it as a "previewed" import;
 * Save queues a job that posts it with a progress counter.
 */
class JournalImportService
{
    public function __construct(
        private readonly JournalService $journals,
        private readonly JournalImportRepositoryInterface $imports,
        private readonly AccountRepositoryInterface $accounts,
        private readonly CostCenterRepositoryInterface $costCenters,
    ) {}

    /**
     * Validates the parsed rows and stores them for the user to review.
     *
     * $tenantId names the target service when a Platform Admin uploads from
     * the combined view; otherwise the current tenant is used.
     *
     * @param  array<int, array<string, mixed>>  $rows
     *
     * @throws JournalImportException
     */
    public function preview(array $rows, int $userId, ?int $tenantId = null): JournalImport
    {
        if ($tenantId !== null) {
            return app(TenantContext::class)->runAs($tenantId, fn () => $this->preview($rows, $userId));
        }

        $entries = $this->journals->prepareImport($rows, $userId);

        return $this->imports->create([
            'user_id' => $userId,
            'status' => JournalImportStatus::Previewed,
            'rows' => $rows,
            'preview' => $this->describe($entries),
            'entries_total' => count($entries),
        ]);
    }

    /**
     * @throws RuntimeException when the import was already saved
     */
    public function start(JournalImport $import): void
    {
        if (! $this->imports->claimForProcessing($import)) {
            throw new RuntimeException('This import has already been saved.');
        }

        ImportJournalEntriesJob::dispatch($import->id, (int) $import->tenant_id);
    }

    /**
     * @return array<int, array{id: int, name: string}>
     */
    public function targetTenants(): array
    {
        return $this->imports->activeTenants()
            ->map(fn ($tenant) => ['id' => $tenant->id, 'name' => $tenant->name])
            ->all();
    }

    /**
     * Runs inside the queued job. Re-validates first (accounts or centers
     * may have changed since the preview), then posts all entries in one
     * transaction, moving the progress counter after each one.
     */
    public function run(int $importId): void
    {
        $import = $this->imports->find($importId);

        if ($import === null || $import->status !== JournalImportStatus::Processing) {
            return;
        }

        try {
            $entries = $this->journals->prepareImport($import->rows, $import->user_id);

            $posted = $this->journals->postImport($entries, fn (int $done) => $this->imports->recordProgress($import, $done));
        } catch (JournalImportException $e) {
            $this->fail($import, $e->rowErrors());

            return;
        } catch (Throwable $e) {
            Log::error('Journal import failed', ['journal_import_id' => $import->id, 'exception' => $e]);
            $this->fail($import, ['Something went wrong while posting. Nothing was posted; please try again.']);

            return;
        }

        $this->imports->update($import, [
            'status' => JournalImportStatus::Completed,
            'entries_processed' => $posted,
        ]);
    }

    /**
     * Called when the job itself dies (timeout, worker killed).
     */
    public function markFailed(int $importId): void
    {
        $import = $this->imports->find($importId);

        if ($import !== null && $import->status === JournalImportStatus::Processing) {
            $this->fail($import, ['The import stopped unexpectedly. Nothing was posted; please upload the file again.']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function present(JournalImport $import): array
    {
        return [
            'id' => $import->id,
            'status' => $import->status->value,
            'status_label' => $import->status->label(),
            'can_save' => $import->status->canBeSaved(),
            'entries_total' => $import->entries_total,
            'entries_processed' => $import->entries_processed,
            'percent' => $import->status === JournalImportStatus::Completed ? 100 : $import->progressPercent(),
            'errors' => $import->errors ?? [],
            'preview' => $import->preview,
        ];
    }

    /**
     * @param  string[]  $errors
     */
    private function fail(JournalImport $import, array $errors): void
    {
        $this->imports->update($import, [
            'status' => JournalImportStatus::Failed,
            'entries_processed' => 0,
            'errors' => $errors,
        ]);
    }

    /**
     * What the preview table shows: each entry with the sides it will
     * actually post on.
     *
     * @param  CreateJournalEntryData[]  $entries
     * @return array<int, array<string, mixed>>
     */
    private function describe(array $entries): array
    {
        $accounts = $this->accounts->all()->keyBy('id');
        $centers = $this->costCenters->allIncludingInactive()->keyBy('id');

        return array_map(fn (CreateJournalEntryData $entry) => [
            'date' => $entry->date,
            'description' => $entry->description,
            'reference' => $entry->reference,
            'total' => collect($entry->lines)->sum('debit'),
            'lines' => array_map(function ($line) use ($accounts, $centers) {
                /** @var Account|null $account */
                $account = $accounts->get($line->accountId);
                /** @var CostCenter|null $center */
                $center = $line->costCenterId !== null ? $centers->get($line->costCenterId) : null;

                return [
                    'account' => $account ? "{$account->code} · {$account->name}" : '—',
                    'cost_center' => $center?->name,
                    'description' => $line->description,
                    'debit' => $line->debit,
                    'credit' => $line->credit,
                ];
            }, $entry->lines),
        ], $entries);
    }
}
