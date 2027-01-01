<?php

namespace App\Http\Requests\PeriodLock;

use Illuminate\Foundation\Http\FormRequest;

class SavePeriodLockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('periods.lock');
    }

    /**
     * A future date would also block today's automatic postings (payments,
     * bookings, reversals), so the latest allowed is today.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'lock_date' => ['present', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    public function lockDate(): ?string
    {
        return $this->validated('lock_date');
    }
}
