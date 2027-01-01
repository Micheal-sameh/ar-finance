<?php

namespace App\Http\Requests\CreditNotes;

use Illuminate\Foundation\Http\FormRequest;

class ListCreditNotesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('invoices.view');
    }

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'search' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function filters(): array
    {
        return $this->only(['from', 'to', 'search']);
    }
}
