<?php

namespace App\Http\Requests\RecurringJournals;

use Illuminate\Foundation\Http\FormRequest;

class ListRecurringJournalsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('journals.view');
    }

    public function rules(): array
    {
        return [];
    }
}
