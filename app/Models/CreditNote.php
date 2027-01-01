<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Posted the moment it is issued, and never edited afterwards.
 */
class CreditNote extends Model
{
    use Auditable;
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'invoice_id',
        'client_id',
        'credit_note_number',
        'issue_date',
        'reason',
        'currency',
        'exchange_rate',
        'subtotal',
        'tax_total',
        'total',
        'base_subtotal',
        'base_tax',
        'base_total',
        'created_by',
    ];

    protected $casts = [
        'issue_date' => 'date',
        'exchange_rate' => 'decimal:6',
        'subtotal' => 'decimal:2',
        'tax_total' => 'decimal:2',
        'total' => 'decimal:2',
        'base_subtotal' => 'decimal:2',
        'base_tax' => 'decimal:2',
        'base_total' => 'decimal:2',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(CreditNoteLine::class);
    }
}
