<?php

namespace App\Models;

use App\Enums\RecurrenceFrequency;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecurringJournal extends Model
{
    use Auditable;
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'description',
        'reference',
        'frequency',
        'anchor_date',
        'next_due_date',
        'end_date',
        'is_active',
        'last_run_at',
        'last_error',
        'created_by',
    ];

    protected $casts = [
        'frequency' => RecurrenceFrequency::class,
        'anchor_date' => 'date',
        'next_due_date' => 'date',
        'end_date' => 'date',
        'is_active' => 'boolean',
        'last_run_at' => 'datetime',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(RecurringJournalLine::class)->orderBy('id');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(RecurringJournalRun::class);
    }

    public function hasEnded(): bool
    {
        return $this->end_date !== null && $this->next_due_date->toDateString() > $this->end_date->toDateString();
    }

    public function isDueOn(string $date): bool
    {
        return $this->is_active && ! $this->hasEnded() && $this->next_due_date->toDateString() <= $date;
    }

    public function status(): string
    {
        return match (true) {
            $this->hasEnded() => 'ended',
            ! $this->is_active => 'paused',
            default => 'active',
        };
    }
}
