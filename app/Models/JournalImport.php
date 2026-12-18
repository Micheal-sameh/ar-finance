<?php

namespace App\Models;

use App\Enums\JournalImportStatus;
use App\Models\Concerns\BelongsToTenant;
use Database\Factories\JournalImportFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JournalImport extends Model
{
    /** @use HasFactory<JournalImportFactory> */
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'status',
        'rows',
        'preview',
        'entries_total',
        'entries_processed',
        'errors',
    ];

    protected $casts = [
        'status' => JournalImportStatus::class,
        'rows' => 'array',
        'preview' => 'array',
        'errors' => 'array',
        'entries_total' => 'integer',
        'entries_processed' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function progressPercent(): int
    {
        return $this->entries_total > 0
            ? (int) floor($this->entries_processed / $this->entries_total * 100)
            : 0;
    }
}
