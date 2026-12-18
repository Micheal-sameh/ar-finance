<?php

namespace App\Http\Requests\ReceiptBooks;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShowReceiptBookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('users.view');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::in(['used', 'unused'])],
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array{status: ?string, search: ?string, from: ?string, to: ?string, page: int}
     */
    public function filters(): array
    {
        return [
            'status' => $this->validated('status') ?: null,
            'search' => $this->validated('search') ?: null,
            'from' => $this->validated('from') ?: null,
            'to' => $this->validated('to') ?: null,
            'page' => (int) ($this->validated('page') ?? 1),
        ];
    }
}
