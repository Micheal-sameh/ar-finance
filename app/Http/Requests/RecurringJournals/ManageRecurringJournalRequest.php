<?php

namespace App\Http\Requests\RecurringJournals;

use Illuminate\Foundation\Http\FormRequest;

class ManageRecurringJournalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('journals.create');
    }

    public function rules(): array
    {
        return [];
    }
}
