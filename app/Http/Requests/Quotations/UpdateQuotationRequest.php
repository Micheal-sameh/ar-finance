<?php

namespace App\Http\Requests\Quotations;

use App\DTOs\CreateQuotationData;
use App\Rules\ExistsInTenant;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateQuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('invoices.create');
    }

    public function rules(): array
    {
        return [
            'client_id' => ['required', new ExistsInTenant('clients')],
            'quotation_number' => [
                'required', 'string', 'max:50',
                Rule::unique('quotations', 'quotation_number')->where('tenant_id', app(TenantContext::class)->id())->ignore($this->route('quotation')),
            ],
            'issue_date' => ['required', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:issue_date'],
            'currency' => ['required', 'string', 'size:3'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.description' => ['required', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0'],
            'lines.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines.*.account_id' => ['required', new ExistsInTenant('accounts')],
        ];
    }

    public function toDto(): CreateQuotationData
    {
        return CreateQuotationData::fromArray($this->validated());
    }
}
