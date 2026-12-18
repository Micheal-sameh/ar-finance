<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A pre-numbered receipt book the platform admin hands to a service (tenant):
 * the book's own number plus the serial range printed in it. Platform-level
 * data, so deliberately not tenant-scoped.
 */
class ReceiptBook extends Model
{
    use Auditable;
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'book_number',
        'serial_from',
        'serial_to',
    ];

    protected $casts = [
        'book_number' => 'integer',
        'serial_from' => 'integer',
        'serial_to' => 'integer',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function serialCount(): int
    {
        return $this->serial_to - $this->serial_from + 1;
    }
}
