<?php

namespace App\Http\Requests\PeriodLock;

use Illuminate\Foundation\Http\FormRequest;

class ShowPeriodLockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('periods.lock');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [];
    }
}
