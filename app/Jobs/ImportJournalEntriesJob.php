<?php

namespace App\Jobs;

use App\Services\JournalImportService;
use App\Support\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Posts a previewed journal import in the background. A queue worker has
 * no logged-in user, so the tenant is passed in and forced for the run.
 */
class ImportJournalEntriesJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(
        public readonly int $journalImportId,
        public readonly int $tenantId,
    ) {}

    public function handle(JournalImportService $imports, TenantContext $tenants): void
    {
        $tenants->runAs($this->tenantId, fn () => $imports->run($this->journalImportId));
    }

    public function failed(?Throwable $exception): void
    {
        app(TenantContext::class)->runAs(
            $this->tenantId,
            fn () => app(JournalImportService::class)->markFailed($this->journalImportId),
        );
    }
}
