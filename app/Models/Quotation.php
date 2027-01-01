<?php

namespace App\Models;

use App\Enums\QuotationStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\LocksForUpdate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An offer to a client. Never posts to the ledger — only the invoice it is
 * converted into does, once that is sent.
 */
class Quotation extends Model
{
    use Auditable;
    use BelongsToTenant;
    use LocksForUpdate;

    protected $fillable = [
        'tenant_id',
        'client_id',
        'quotation_number',
        'issue_date',
        'valid_until',
        'status',
        'currency',
        'notes',
        'converted_invoice_id',
    ];

    protected $casts = [
        'issue_date' => 'date',
        'valid_until' => 'date',
        'status' => QuotationStatus::class,
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(QuotationLine::class);
    }

    public function convertedInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'converted_invoice_id');
    }

    public function subtotal(): float
    {
        return round($this->lines->sum(fn (QuotationLine $line) => $line->subtotal()), 2);
    }

    public function totalTax(): float
    {
        return round($this->lines->sum(fn (QuotationLine $line) => $line->taxAmount()), 2);
    }

    public function total(): float
    {
        return round($this->subtotal() + $this->totalTax(), 2);
    }
}
