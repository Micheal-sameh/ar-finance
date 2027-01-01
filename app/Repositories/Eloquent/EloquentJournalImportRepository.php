<?php

namespace App\Repositories\Eloquent;

use App\Enums\JournalImportStatus;
use App\Models\JournalImport;
use App\Models\Tenant;
use App\Repositories\Contracts\JournalImportRepositoryInterface;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EloquentJournalImportRepository implements JournalImportRepositoryInterface
{
    public function activeTenants(): Collection
    {
        return Tenant::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
    }

    public function find(int $id): ?JournalImport
    {
        return JournalImport::query()->find($id);
    }

    public function create(array $attributes): JournalImport
    {
        return JournalImport::create($attributes);
    }

    public function update(JournalImport $import, array $attributes): JournalImport
    {
        $import->update($attributes);

        return $import;
    }

    public function claimForProcessing(JournalImport $import): bool
    {
        $claimed = JournalImport::query()
            ->whereKey($import->id)
            ->where('status', JournalImportStatus::Previewed->value)
            ->update(['status' => JournalImportStatus::Processing->value, 'entries_processed' => 0]);

        if ($claimed > 0) {
            $import->refresh();
        }

        return $claimed > 0;
    }

    public function recordProgress(JournalImport $import, int $processed): void
    {
        $this->progressConnection()
            ->table('journal_imports')
            ->where('id', $import->id)
            ->update(['entries_processed' => $processed]);
    }

    /**
     * A second connection to the same database, because an update made on
     * the posting transaction's own connection stays invisible to the page
     * polling for progress until the whole import commits. (An in-memory
     * SQLite database exists only on its one connection, so it reuses it.)
     */
    private function progressConnection(): ConnectionInterface
    {
        $default = DB::connection();
        $config = $default->getConfig();

        if (($config['driver'] ?? null) === 'sqlite') {
            return $default;
        }

        // force: a queue worker keeps connections between calls and jobs, so
        // replace the previous one instead of failing on the taken name.
        return DB::connectUsing('journal_import_progress', $config, force: true);
    }
}
