<?php

namespace App\Repositories\Contracts;

use App\Models\AuditLog;
use App\Models\Tenant;
use Illuminate\Support\Collection;

interface PeriodLockRepositoryInterface
{
    public function findTenant(int $tenantId): ?Tenant;

    public function saveLockDate(Tenant $tenant, ?string $lockDate): void;

    public function recordChange(int $tenantId, int $userId, ?string $from, ?string $to): void;

    /**
     * Newest first.
     *
     * @return Collection<int, AuditLog>
     */
    public function changes(int $tenantId, int $limit): Collection;
}
