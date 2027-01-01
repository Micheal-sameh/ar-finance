<?php

namespace App\Http\Requests\CreditNotes;

use App\DTOs\CreateCreditNoteData;
use App\Rules\ExistsInTenant;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCreditNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('invoices.manage');
    }

    public function rules(): array
    {
        return [
            'credit_note_number' => [
                'required', 'string', 'max:50',
                Rule::unique('credit_notes', 'credit_note_number')->where('tenant_id', app(TenantContext::class)->id()),
            ],
            'issue_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:255'],
            'fx_gain_loss_account_id' => ['nullable', new ExistsInTenant('accounts')],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.invoice_line_id' => ['required', 'integer', 'distinct'],
            'lines.*.amount' => ['required', 'numeric', 'min:0.01'],
        ];
    }

    public function toDto(): CreateCreditNoteData
    {
        $data = $this->validated();

        return new CreateCreditNoteData(
            creditNoteNumber: $data['credit_note_number'],
            issueDate: $data['issue_date'],
            reason: $data['reason'] ?? null,
            amounts: array_map('floatval', array_column($data['lines'], 'amount', 'invoice_line_id')),
            fxGainLossAccountId: isset($data['fx_gain_loss_account_id']) ? (int) $data['fx_gain_loss_account_id'] : null,
        );
    }
}
