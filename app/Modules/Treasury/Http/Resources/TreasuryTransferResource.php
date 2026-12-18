<?php

namespace App\Modules\Treasury\Http\Resources;

use App\Modules\Treasury\Models\TreasuryTransfer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TreasuryTransfer
 */
class TreasuryTransferResource extends JsonResource
{
    /**
     * @param  bool|null  $canManage  Pass it once for a whole page of rows; the policy check looks up the tenant each time it runs.
     */
    public function __construct(TreasuryTransfer $resource, private readonly ?bool $canManage = null)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $user = $request->user();
        $canManage = $this->canManage ?? $user->can('manage', TreasuryTransfer::class);
        // Whoever asked for a request cannot decide it, except a Platform user, who can do anything.
        $isOwnRequest = $this->type->needsAcceptance() && $this->requested_by === $user->id && ! $user->isPlatformAdmin();

        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'tenant_id' => $this->tenant_id,
            'tenant_name' => $this->tenant?->name,
            'transfer_date' => $this->transfer_date->toDateString(),
            'requested_amount' => $this->requested_amount,
            'accepted_amount' => $this->accepted_amount,
            'tenant_account' => $this->tenantAccount ? "{$this->tenantAccount->code} {$this->tenantAccount->name}" : null,
            'treasury_account_id' => $this->treasury_account_id,
            'treasury_account' => $this->treasuryAccount ? "{$this->treasuryAccount->code} {$this->treasuryAccount->name}" : null,
            'counter_account' => $this->counterAccount ? "{$this->counterAccount->code} {$this->counterAccount->name}" : null,
            'reference' => $this->reference,
            'notes' => $this->notes,
            'reject_reason' => $this->reject_reason,
            'requested_by' => $this->requester?->name,
            'decided_by' => $this->decider?->name,
            'decided_at' => $this->decided_at?->toDateTimeString(),
            'can_decide' => $canManage && ! $isOwnRequest && $this->status->isDecidable(),
            'can_void' => $canManage && ! $isOwnRequest && $this->status->isVoidable(),
        ];
    }
}
