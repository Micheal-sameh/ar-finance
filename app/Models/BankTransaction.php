<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\LocksForUpdate;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankTransaction extends Model
{
    use BelongsToTenant;
    use HasFactory;
    use LocksForUpdate;

    protected $fillable = [
        'tenant_id',
        'bank_account_id',
        'date',
        'description',
        'amount',
        'matched_journal_line_id',
        'bank_reconciliation_id',
    ];

    protected $casts = [
        'date' => 'date',
        'amount' => 'decimal:2',
    ];

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function matchedJournalLine(): BelongsTo
    {
        return $this->belongsTo(JournalLine::class, 'matched_journal_line_id');
    }

    public function bankReconciliation(): BelongsTo
    {
        return $this->belongsTo(BankReconciliation::class);
    }

    public function isReconciled(): bool
    {
        return $this->bank_reconciliation_id !== null;
    }

    public function isMatched(): bool
    {
        return $this->matched_journal_line_id !== null;
    }
}
