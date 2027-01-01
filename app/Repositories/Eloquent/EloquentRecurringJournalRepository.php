<?php

namespace App\Repositories\Eloquent;

use App\Models\RecurringJournal;
use App\Models\RecurringJournalRun;
use App\Models\Scopes\TenantScope;
use App\Repositories\Contracts\RecurringJournalRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EloquentRecurringJournalRepository implements RecurringJournalRepositoryInterface
{
    public function paginate(int $perPage = 25): LengthAwarePaginator
    {
        return RecurringJournal::query()
            ->with('lines')
            ->orderByDesc('is_active')
            ->orderBy('next_due_date')
            ->orderBy('id')
            ->paginate($perPage);
    }

    public function dueAcrossTenants(string $date): Collection
    {
        return RecurringJournal::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('is_active', true)
            ->whereDate('next_due_date', '<=', $date)
            ->where(fn ($query) => $query->whereNull('end_date')->orWhereColumn('next_due_date', '<=', 'end_date'))
            ->whereHas('tenant', fn ($query) => $query->where('is_active', true))
            ->orderBy('id')
            ->get(['id', 'tenant_id', 'description']);
    }

    public function lock(int $id): ?RecurringJournal
    {
        return RecurringJournal::query()
            ->with(['lines.account', 'lines.costCenter'])
            ->lockForUpdate()
            ->find($id);
    }

    public function create(array $attributes, array $lines): RecurringJournal
    {
        return DB::transaction(function () use ($attributes, $lines) {
            $template = RecurringJournal::create($attributes);
            $template->lines()->createMany($lines);

            return $template;
        });
    }

    public function update(RecurringJournal $template, array $attributes, array $lines): void
    {
        DB::transaction(function () use ($template, $attributes, $lines) {
            // Waits for a posting in progress, so it never reads half-replaced lines.
            RecurringJournal::query()->whereKey($template->id)->lockForUpdate()->first();

            $template->update($attributes);
            $template->lines()->delete();
            $template->lines()->createMany($lines);
        });
    }

    public function delete(RecurringJournal $template): void
    {
        $template->delete();
    }

    public function withLines(RecurringJournal $template): RecurringJournal
    {
        return $template->load('lines');
    }

    public function hasRun(RecurringJournal $template, string $dueDate): bool
    {
        return $template->runs()->where('due_date', $dueDate)->exists();
    }

    public function claimRun(RecurringJournal $template, string $dueDate): ?RecurringJournalRun
    {
        try {
            return $template->runs()->create(['due_date' => $dueDate]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    public function recordRun(RecurringJournal $template, array $attributes): void
    {
        $template->forceFill($attributes)->saveQuietly();
    }

    public function recordFailure(int $id, string $error): void
    {
        RecurringJournal::query()->find($id)?->forceFill(['last_run_at' => now(), 'last_error' => $error])->saveQuietly();
    }
}
