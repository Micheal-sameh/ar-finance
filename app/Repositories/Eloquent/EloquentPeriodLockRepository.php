<?php

namespace App\Repositories\Eloquent;

use App\Models\AuditLog;
use App\Models\Tenant;
use App\Repositories\Contracts\PeriodLockRepositoryInterface;
use Illuminate\Support\Collection;

class EloquentPeriodLockRepository implements PeriodLockRepositoryInterface
{
    private const ACTION = 'period_lock';

    public function findTenant(int $tenantId): ?Tenant
    {
        return Tenant::query()->find($tenantId);
    }

    public function saveLockDate(Tenant $tenant, ?string $lockDate): void
    {
        $tenant->forceFill(['lock_date' => $lockDate])->save();
    }

    public function recordChange(int $tenantId, int $userId, ?string $from, ?string $to): void
    {
        AuditLog::create([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'auditable_type' => Tenant::class,
            'auditable_id' => $tenantId,
            'action' => self::ACTION,
            'before' => ['lock_date' => $from],
            'after' => ['lock_date' => $to],
        ]);
    }

    public function changes(int $tenantId, int $limit): Collection
    {
        return AuditLog::query()
            ->with('user')
            ->where('auditable_type', Tenant::class)
            ->where('auditable_id', $tenantId)
            ->where('action', self::ACTION)
            ->latest('id')
            ->limit($limit)
            ->get();
    }
}
