<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One posted due date of a template. The unique (template, due date) index is
 * what stops two overlapping scheduler runs posting the same date twice.
 * `due_date` is deliberately not cast, so it is always stored as Y-m-d.
 */
class RecurringJournalRun extends Model
{
    protected $fillable = [
        'due_date',
        'journal_entry_id',
    ];
}
