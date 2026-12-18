<?php

namespace App\Modules\Treasury\Models;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Concerns\Auditable;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\Treasury\Enums\TreasuryTransferStatus;
use App\Modules\Treasury\Enums\TreasuryTransferType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One movement of money through the treasury. Deliberately not tenant-scoped:
 * it belongs to two ledgers at once (the treasury's and the tenant's), so
 * the repository applies the visibility rules itself.
 */
class TreasuryTransfer extends Model
{
    use Auditable;

    protected $fillable = [
        'treasury_tenant_id',
        'tenant_id',
        'type',
        'status',
        'requested_amount',
        'accepted_amount',
        'transfer_date',
        'tenant_account_id',
        'treasury_account_id',
        'counter_account_id',
        'reference',
        'notes',
        'reject_reason',
        'requested_by',
        'decided_by',
        'decided_at',
        'voided_by',
        'voided_at',
    ];

    protected $casts = [
        'type' => TreasuryTransferType::class,
        'status' => TreasuryTransferStatus::class,
        'requested_amount' => 'decimal:2',
        'accepted_amount' => 'decimal:2',
        'transfer_date' => 'date',
        'decided_at' => 'datetime',
        'voided_at' => 'datetime',
    ];

    /**
     * A transfer is part of both books, so its audit trail is written to the
     * treasury's log and to the depositing tenant's, instead of only to the
     * tenant (which would hide the treasurer's own accepts and voids).
     */
    protected function recordAudit(string $action, ?array $before, ?array $after): void
    {
        foreach (array_unique(array_filter([$this->treasury_tenant_id, $this->tenant_id])) as $tenantId) {
            AuditLog::create([
                'tenant_id' => $tenantId,
                'user_id' => auth()->id(),
                'auditable_type' => static::class,
                'auditable_id' => $this->getKey(),
                'action' => $action,
                'before' => $before,
                'after' => $after,
            ]);
        }
    }

    /**
     * What was actually posted (or, until accepted, what was asked for).
     */
    public function amount(): float
    {
        return (float) ($this->accepted_amount ?? $this->requested_amount);
    }

    /**
     * The tenant whose books a decision on this transfer is made in — the
     * treasury's, not the depositing tenant's (used by EnsureTenantContext
     * for a Platform Admin acting without a switched-in tenant).
     */
    public function actingTenantId(): int
    {
        return $this->treasury_tenant_id;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function treasuryTenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'treasury_tenant_id');
    }

    public function tenantAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'tenant_account_id')->withoutGlobalScopes();
    }

    public function treasuryAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'treasury_account_id')->withoutGlobalScopes();
    }

    public function counterAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'counter_account_id')->withoutGlobalScopes();
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
