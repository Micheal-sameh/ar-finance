<?php

namespace App\Services;

use App\DTOs\CreateJournalEntryData;
use App\DTOs\JournalLineData;
use App\DTOs\RecurringJournalData;
use App\Enums\AccountType;
use App\Enums\CostCenterType;
use App\Enums\JournalSourceType;
use App\Models\Account;
use App\Models\RecurringJournal;
use App\Models\RecurringJournalLine;
use App\Repositories\Contracts\AccountRepositoryInterface;
use App\Repositories\Contracts\RecurringJournalRepositoryInterface;
use App\Support\TenantContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Journal entry templates posted on a schedule. Nothing here may depend on a
 * logged-in user: the scheduler has none and works through TenantContext.
 */
class RecurringJournalService
{
    public function __construct(
        private readonly RecurringJournalRepositoryInterface $templates,
        private readonly AccountRepositoryInterface $accounts,
        private readonly JournalService $journals,
        private readonly TenantContext $tenantContext,
    ) {}

    public function paginate(): LengthAwarePaginator
    {
        return $this->templates->paginate()->through(fn (RecurringJournal $template) => [
            'id' => $template->id,
            'description' => $template->description,
            'reference' => $template->reference,
            'frequency' => $template->frequency->label(),
            'next_due_date' => $template->next_due_date->toDateString(),
            'end_date' => $template->end_date?->toDateString(),
            'status' => $template->status(),
            'amount' => round($template->lines->sum(fn (RecurringJournalLine $line) => round((float) $line->debit * (float) ($line->exchange_rate ?? 1), 2)), 2),
            'last_run_at' => $template->last_run_at?->toJSON(),
            'last_error' => $template->last_error,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function formData(RecurringJournal $template): array
    {
        return [
            'id' => $template->id,
            'description' => $template->description,
            'reference' => $template->reference,
            'frequency' => $template->frequency->value,
            'next_due_date' => $template->next_due_date->toDateString(),
            'end_date' => $template->end_date?->toDateString(),
            'lines' => $this->templates->withLines($template)->lines->map(fn (RecurringJournalLine $line) => [
                'account_id' => $line->account_id,
                'debit' => (float) $line->debit > 0 ? $line->debit : '',
                'credit' => (float) $line->credit > 0 ? $line->credit : '',
                'cost_center_id' => $line->cost_center_id,
                'description' => $line->description ?? '',
                'exchange_rate' => $line->exchange_rate === null ? null : (string) (float) $line->exchange_rate,
            ])->all(),
        ];
    }

    /**
     * @throws RuntimeException
     */
    public function create(RecurringJournalData $data, int $createdBy): RecurringJournal
    {
        $lines = $this->checkedLines($data, $createdBy);

        return $this->templates->create([
            ...$this->attributes($data),
            'anchor_date' => $data->nextDueDate,
            'created_by' => $createdBy,
            'is_active' => true,
        ], $lines);
    }

    /**
     * @throws RuntimeException
     */
    public function update(RecurringJournal $template, RecurringJournalData $data): void
    {
        $lines = $this->checkedLines($data, $template->created_by);
        $attributes = [...$this->attributes($data), 'last_error' => null];

        // Only a new schedule moves the anchor: 28 February of a "31st" schedule must stay a 31st.
        if ($data->nextDueDate !== $template->next_due_date->toDateString() || $data->frequency !== $template->frequency) {
            $attributes['anchor_date'] = $data->nextDueDate;
        }

        $this->templates->update($template, $attributes, $lines);
    }

    public function wasPosted(RecurringJournal $template, string $dueDate): bool
    {
        return $this->templates->hasRun($template, $dueDate);
    }

    public function setActive(RecurringJournal $template, bool $active): void
    {
        $template->update(['is_active' => $active]);
    }

    public function delete(RecurringJournal $template): void
    {
        $this->templates->delete($template);
    }

    /**
     * Posts everything due on or before $today, one date at a time. A template
     * that fails keeps its date and error, and the rest carry on.
     *
     * @return array{posted: int, failures: array<int, string>} failures keyed by template id
     */
    public function postDue(string $today): array
    {
        $result = ['posted' => 0, 'failures' => []];

        foreach ($this->templates->dueAcrossTenants($today) as $template) {
            $this->tenantContext->runAs($template->tenant_id, function () use ($template, $today, &$result) {
                try {
                    while (($posted = $this->postNext($template->id, $today)) !== null) {
                        $result['posted'] += $posted;
                    }
                } catch (Throwable $e) {
                    report($e);

                    // Database messages are not for users; everything else explains itself.
                    $message = $e instanceof QueryException ? 'The entry could not be saved. Ask support to check the server log.' : $e->getMessage();

                    $this->templates->recordFailure($template->id, $message);
                    $result['failures'][$template->id] = $message;
                }
            });
        }

        return $result;
    }

    /**
     * Posts the template's next due date, all or nothing.
     *
     * @return int|null entries posted (0 when the date already was), null when nothing is due
     */
    private function postNext(int $id, string $today): ?int
    {
        return DB::transaction(function () use ($id, $today) {
            $template = $this->templates->lock($id);

            if ($template === null || ! $template->isDueOn($today)) {
                return null;
            }

            $due = $template->next_due_date->toDateString();
            $run = $this->templates->claimRun($template, $due);

            if ($run !== null) {
                $entry = $this->journals->postJournalEntry($this->entryData($template, $due));
                $run->update(['journal_entry_id' => $entry->id]);
            }

            $this->templates->recordRun($template, [
                'next_due_date' => $template->frequency->dateAfter(
                    $template->anchor_date->toImmutable(),
                    $template->next_due_date->toImmutable(),
                )->toDateString(),
                'last_run_at' => now(),
                'last_error' => null,
            ]);

            return $run === null ? 0 : 1;
        });
    }

    /**
     * The journal entry a template makes on $date, checked against the chart
     * of accounts as it is now. postJournalEntry itself does not look at
     * inactive accounts or cost centers.
     *
     * @throws RuntimeException
     */
    private function entryData(RecurringJournal $template, string $date): CreateJournalEntryData
    {
        $baseCurrency = $this->baseCurrency();

        $lines = $template->lines->map(function (RecurringJournalLine $line) use ($baseCurrency) {
            $account = $line->account ?? throw new RuntimeException('An account on this template was deleted. Edit the template.');

            if (! $account->is_active) {
                throw new RuntimeException("Account {$account->code} is inactive.");
            }

            $this->assertCenterFits($line, $account);

            $currency = $account->currency === $baseCurrency ? null : $account->currency;

            if ($currency !== $line->currency) {
                throw new RuntimeException("The currency of account {$account->code} changed. Edit the template and check its amounts and rate.");
            }

            return $currency === null
                ? new JournalLineData($account->id, (float) $line->debit, (float) $line->credit, $line->cost_center_id, $line->description)
                : JournalLineData::foreign($account->id, (float) $line->debit, (float) $line->credit, $currency, (float) $line->exchange_rate, $line->cost_center_id, $line->description);
        })->all();

        return new CreateJournalEntryData(
            date: $date,
            description: $template->description,
            reference: $template->reference,
            sourceType: JournalSourceType::Recurring,
            sourceId: $template->id,
            createdBy: $template->created_by,
            lines: $lines,
        );
    }

    /**
     * @throws RuntimeException
     */
    private function assertCenterFits(RecurringJournalLine $line, Account $account): void
    {
        $center = $line->costCenter;

        if ($center !== null && ! $center->is_active) {
            throw new RuntimeException("Cost center \"{$center->name}\" is inactive.");
        }

        $required = match ($account->type) {
            AccountType::Revenue => CostCenterType::Profit,
            AccountType::Expense => CostCenterType::Cost,
            default => null,
        };

        $missing = $center === null && ((float) $line->debit > 0 || (float) $line->credit > 0);

        if ($missing || ($required !== null && $center?->type !== $required)) {
            throw new RuntimeException("The line on account {$account->code} needs a ".($required === CostCenterType::Profit ? 'profit' : 'cost').' center.');
        }
    }

    /**
     * The template's lines as they will be stored, refused if the entry they
     * make could not be posted today.
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws RuntimeException
     */
    private function checkedLines(RecurringJournalData $data, int $createdBy): array
    {
        $baseCurrency = $this->baseCurrency();
        $currencies = $this->accounts->filtered()->pluck('currency', 'id');

        $lines = array_map(function (array $line) use ($currencies, $baseCurrency) {
            $foreign = ($currencies[$line['account_id']] ?? $baseCurrency) !== $baseCurrency;

            return [
                ...$line,
                'currency' => $foreign ? $currencies[$line['account_id']] : null,
                'exchange_rate' => $foreign ? $line['exchange_rate'] : null,
            ];
        }, $data->lines);

        $draft = new RecurringJournal([...$this->attributes($data), 'created_by' => $createdBy]);
        $draft->setRelation('lines', $this->draftLines($lines));

        $entry = $this->entryData($draft, $data->nextDueDate);
        $this->journals->assertBalanced($entry);
        $this->journals->assertPostable($entry);

        if ($this->journals->totals($entry)[0] <= 0) {
            throw new RuntimeException('Enter the amounts: the entry has no value.');
        }

        return $lines;
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return Collection<int, RecurringJournalLine>
     */
    private function draftLines(array $lines): Collection
    {
        $models = (new RecurringJournalLine)->newCollection(array_map(fn (array $line) => new RecurringJournalLine($line), $lines));

        return $models->load(['account', 'costCenter']);
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(RecurringJournalData $data): array
    {
        return [
            'description' => $data->description,
            'reference' => $data->reference,
            'frequency' => $data->frequency,
            'next_due_date' => $data->nextDueDate,
            'end_date' => $data->endDate,
        ];
    }

    private function baseCurrency(): string
    {
        return $this->tenantContext->tenant()?->base_currency ?? 'EGP';
    }
}
