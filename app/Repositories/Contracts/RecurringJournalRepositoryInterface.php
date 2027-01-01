<?php

namespace App\Repositories\Contracts;

use App\Models\RecurringJournal;
use App\Models\RecurringJournalRun;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface RecurringJournalRepositoryInterface
{
    public function paginate(int $perPage = 25): LengthAwarePaginator;

    /**
     * Every service's templates that are due on or before $date.
     *
     * @return Collection<int, RecurringJournal> id, tenant_id and description only
     */
    public function dueAcrossTenants(string $date): Collection;

    /**
     * The template locked for the current transaction, with its lines, accounts and cost centers.
     */
    public function lock(int $id): ?RecurringJournal;

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function create(array $attributes, array $lines): RecurringJournal;

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function update(RecurringJournal $template, array $attributes, array $lines): void;

    public function delete(RecurringJournal $template): void;

    public function withLines(RecurringJournal $template): RecurringJournal;

    public function hasRun(RecurringJournal $template, string $dueDate): bool;

    /**
     * Reserves a due date. Null when it has already been taken.
     */
    public function claimRun(RecurringJournal $template, string $dueDate): ?RecurringJournalRun;

    /**
     * Writes what the scheduler did, without an audit row per attempt.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function recordRun(RecurringJournal $template, array $attributes): void;

    public function recordFailure(int $id, string $error): void;
}
