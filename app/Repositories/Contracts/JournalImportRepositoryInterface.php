<?php

namespace App\Repositories\Contracts;

use App\Models\JournalImport;
use App\Models\Tenant;
use Illuminate\Support\Collection;

interface JournalImportRepositoryInterface
{
    /**
     * Active services a Platform Admin can import into from the combined view.
     *
     * @return Collection<int, Tenant>
     */
    public function activeTenants(): Collection;

    public function find(int $id): ?JournalImport;

    public function create(array $attributes): JournalImport;

    public function update(JournalImport $import, array $attributes): JournalImport;

    /**
     * Atomically moves a previewed import to "processing". False when it was
     * already started (a double click or a second tab), so it is never
     * queued twice.
     */
    public function claimForProcessing(JournalImport $import): bool;

    /**
     * Writes the progress counter on a connection of its own, so the bar
     * moves while the job's posting transaction is still open.
     */
    public function recordProgress(JournalImport $import, int $processed): void;
}
