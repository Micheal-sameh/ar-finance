<?php

namespace App\Http\Requests\Quotations;

use Illuminate\Foundation\Http\FormRequest;

class ListQuotationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('invoices.view');
    }

    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string'],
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
        return $this->only(['status', 'from', 'to', 'search']);
    }
}
