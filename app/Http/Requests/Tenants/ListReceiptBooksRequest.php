<?php

namespace App\Http\Requests\Tenants;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListReceiptBooksRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('tenants.manage');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['has_unused', 'fully_used', 'none_used'])],
            'service' => ['nullable', 'integer', 'exists:tenants,id'],
        ];
    }

    /**
     * @return array{search: ?string, status: ?string, service: ?int}
     */
    public function filters(): array
    {
        return [
            'search' => $this->validated('search') ?: null,
            'status' => $this->validated('status') ?: null,
            'service' => ($this->validated('service') ?? null) ? (int) $this->validated('service') : null,
        ];
    }
}
