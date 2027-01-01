<?php

namespace App\Services;

use App\Exceptions\PeriodLockedException;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Repositories\Contracts\PeriodLockRepositoryInterface;
use App\Support\TenantContext;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * "Close a month": each service has a lock date, and nothing dated on or
 * before it may be posted to its ledger.
 */
class PeriodLockService
{
    public function __construct(
        private readonly PeriodLockRepositoryInterface $periodLocks,
        private readonly TenantContext $tenantContext,
    ) {}

    /**
     * Read fresh every time: a queue worker outlives many changes.
     *
     * @throws PeriodLockedException
     */
    public function assertOpen(?int $tenantId, string $date): void
    {
        $tenant = $tenantId !== null ? $this->periodLocks->findTenant($tenantId) : null;

        if ($tenant?->lock_date === null) {
            return;
        }

        $lockDate = $tenant->lock_date->toDateString();
        $date = Carbon::parse($date)->toDateString();

        if ($date <= $lockDate) {
            throw PeriodLockedException::forDate($tenant->name, $lockDate, $date);
        }
    }

    /**
     * @return array{lockDate: ?string, history: array<int, array{id: int, changed_at: string, user: ?string, from: ?string, to: ?string}>}
     */
    public function overview(): array
    {
        $tenant = $this->currentTenant();

        return [
            'lockDate' => $tenant->lock_date?->toDateString(),
            'history' => $this->periodLocks->changes($tenant->id, 20)
                ->map(fn (AuditLog $log) => [
                    'id' => $log->id,
                    'changed_at' => $log->created_at->toIso8601String(),
                    'user' => $log->user?->name,
                    'from' => $log->before['lock_date'] ?? null,
                    'to' => $log->after['lock_date'] ?? null,
                ])
                ->all(),
        ];
    }

    /**
     * Sets, moves or (with null) removes the current service's lock date.
     */
    public function change(?string $lockDate, int $userId): void
    {
        $tenant = $this->currentTenant();

        DB::transaction(function () use ($tenant, $lockDate, $userId) {
            $from = $tenant->lock_date?->toDateString();

            if ($from === $lockDate) {
                return;
            }

            $this->periodLocks->saveLockDate($tenant, $lockDate);
            $this->periodLocks->recordChange($tenant->id, $userId, $from, $lockDate);
        });
    }

    private function currentTenant(): Tenant
    {
        $tenantId = $this->tenantContext->id();

        return ($tenantId !== null ? $this->periodLocks->findTenant($tenantId) : null)
            ?? throw new RuntimeException('Switch into a single service to close its books.');
    }
}
