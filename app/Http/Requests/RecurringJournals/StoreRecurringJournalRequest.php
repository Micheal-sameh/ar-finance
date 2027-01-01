<?php

namespace App\Http\Requests\RecurringJournals;

use App\DTOs\RecurringJournalData;
use App\Enums\RecurrenceFrequency;
use App\Http\Requests\Journals\StoreJournalEntryRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * A template is a manual entry without a date, so it extends that request and
 * inherits its permission and line checks (cost and profit centers, rates).
 */
class StoreRecurringJournalRequest extends StoreJournalEntryRequest
{
    public function rules(): array
    {
        return [
            ...Arr::except(parent::rules(), ['date', 'receipt_number']),
            'frequency' => ['required', Rule::enum(RecurrenceFrequency::class)],
            // Every missed date is posted, so a mistyped year must not slip through.
            'next_due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.today()->subYear()->toDateString()],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:next_due_date'],
        ];
    }

    public function recurringData(): RecurringJournalData
    {
        $data = $this->validated();

        return new RecurringJournalData(
            description: $data['description'],
            reference: $data['reference'] ?? null,
            frequency: RecurrenceFrequency::from($data['frequency']),
            nextDueDate: $data['next_due_date'],
            endDate: $data['end_date'] ?? null,
            lines: array_map(fn (array $line) => [
                'account_id' => (int) $line['account_id'],
                'debit' => round((float) $line['debit'], 2),
                'credit' => round((float) $line['credit'], 2),
                'cost_center_id' => isset($line['cost_center_id']) ? (int) $line['cost_center_id'] : null,
                'exchange_rate' => isset($line['exchange_rate']) ? (float) $line['exchange_rate'] : null,
                'description' => $line['description'] ?? null,
            ], array_values($data['lines'])),
        );
    }
}
