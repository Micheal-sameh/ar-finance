<?php

namespace App\Http\Requests\Quotations;

use App\DTOs\ConvertQuotationData;
use App\Rules\ExistsInTenant;
use App\Services\ExchangeRateService;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConvertQuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('invoices.create');
    }

    public function rules(): array
    {
        return [
            'invoice_number' => [
                'required', 'string', 'max:50',
                Rule::unique('invoices', 'invoice_number')->where('tenant_id', app(TenantContext::class)->id()),
            ],
            'issue_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:issue_date'],
            // Without this a foreign-currency invoice would post at 1:1.
            'exchange_rate' => [
                Rule::requiredIf(fn () => $this->route('quotation')->currency !== app(ExchangeRateService::class)->baseCurrency()),
                'nullable', 'numeric', 'gt:0',
            ],
            'receivable_account_id' => ['required', new ExistsInTenant('accounts')],
            'tax_payable_account_id' => ['nullable', new ExistsInTenant('accounts')],
        ];
    }

    public function toDto(): ConvertQuotationData
    {
        $data = $this->validated();

        return new ConvertQuotationData(
            invoiceNumber: $data['invoice_number'],
            issueDate: $data['issue_date'],
            dueDate: $data['due_date'],
            exchangeRate: (float) ($data['exchange_rate'] ?? 1),
            receivableAccountId: (int) $data['receivable_account_id'],
            taxPayableAccountId: isset($data['tax_payable_account_id']) ? (int) $data['tax_payable_account_id'] : null,
        );
    }
}
