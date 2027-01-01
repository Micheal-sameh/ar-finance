<?php

namespace App\Services;

use App\DTOs\ConvertQuotationData;
use App\DTOs\CreateInvoiceData;
use App\DTOs\CreateQuotationData;
use App\DTOs\InvoiceLineData;
use App\Enums\QuotationStatus;
use App\Models\Invoice;
use App\Models\Quotation;
use App\Models\QuotationLine;
use App\Repositories\Contracts\QuotationRepositoryInterface;
use App\Support\TenantContext;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Quotations never post to the ledger. Converting one creates a draft
 * invoice, once; that invoice posts only when it is sent.
 */
class QuotationService
{
    public function __construct(
        private readonly QuotationRepositoryInterface $quotations,
        private readonly InvoiceService $invoices,
    ) {}

    /**
     * @param  array{status?: string, from?: string, to?: string, search?: string}  $filters
     */
    public function paginate(array $filters, bool $withTenantName, int $perPage = 25): LengthAwarePaginator
    {
        return $this->quotations->paginate($filters, $perPage)
            ->through(fn (Quotation $quotation) => [
                ...$quotation->toArray(),
                'total' => $quotation->total(),
                'tenant_name' => $withTenantName ? $quotation->tenant?->name : null,
            ]);
    }

    /**
     * @return array<string, int>
     */
    public function statusCounts(): array
    {
        return $this->quotations->statusCounts();
    }

    public function find(int $id): ?Quotation
    {
        return $this->quotations->find($id);
    }

    public function create(CreateQuotationData $data): Quotation
    {
        return DB::transaction(fn () => $this->quotations->create(
            attributes: [
                'tenant_id' => app(TenantContext::class)->id(),
                'status' => QuotationStatus::Draft,
                ...$this->header($data),
            ],
            lines: $this->lines($data),
        ));
    }

    public function update(Quotation $quotation, CreateQuotationData $data): Quotation
    {
        return DB::transaction(function () use ($quotation, $data) {
            $quotation->lockAndRefresh();

            if (! $quotation->status->isEditable()) {
                throw new RuntimeException("Quotation {$quotation->quotation_number} can only be edited while it is a draft.");
            }

            return $this->quotations->update($quotation, $this->header($data), $this->lines($data));
        });
    }

    public function send(Quotation $quotation): Quotation
    {
        return $this->move($quotation, QuotationStatus::Draft, QuotationStatus::Sent, 'Only a draft quotation can be marked as sent.');
    }

    public function accept(Quotation $quotation): Quotation
    {
        return $this->move($quotation, QuotationStatus::Sent, QuotationStatus::Accepted, 'Only a sent quotation can be accepted.');
    }

    public function decline(Quotation $quotation): Quotation
    {
        return $this->move($quotation, QuotationStatus::Sent, QuotationStatus::Declined, 'Only a sent quotation can be declined.');
    }

    public function convertToInvoice(Quotation $quotation, ConvertQuotationData $data): Invoice
    {
        return DB::transaction(function () use ($quotation, $data) {
            $quotation->lockAndRefresh();

            if (! $quotation->status->isConvertible()) {
                throw new RuntimeException("Quotation {$quotation->quotation_number} is {$quotation->status->value} and can't be converted to an invoice.");
            }

            $quotation->load('lines');

            if ($quotation->totalTax() > 0 && ! $data->taxPayableAccountId) {
                throw new RuntimeException("Quotation {$quotation->quotation_number} has tax, so a tax payable account is needed.");
            }

            $invoice = $this->invoices->create(new CreateInvoiceData(
                clientId: $quotation->client_id,
                invoiceNumber: $data->invoiceNumber,
                issueDate: $data->issueDate,
                dueDate: $data->dueDate,
                currency: $quotation->currency,
                exchangeRate: $data->exchangeRate,
                receivableAccountId: $data->receivableAccountId,
                taxPayableAccountId: $data->taxPayableAccountId,
                lines: $quotation->lines->map(fn (QuotationLine $line) => new InvoiceLineData(
                    description: $line->description,
                    quantity: (float) $line->quantity,
                    unitPrice: (float) $line->unit_price,
                    taxRate: (float) $line->tax_rate,
                    accountId: $line->account_id,
                ))->all(),
            ));

            $this->quotations->update($quotation, [
                'status' => QuotationStatus::Converted,
                'converted_invoice_id' => $invoice->id,
            ]);

            return $invoice;
        });
    }

    private function move(Quotation $quotation, QuotationStatus $from, QuotationStatus $to, string $refusal): Quotation
    {
        return DB::transaction(function () use ($quotation, $from, $to, $refusal) {
            $quotation->lockAndRefresh();

            if ($quotation->status !== $from) {
                throw new RuntimeException($refusal);
            }

            return $this->quotations->update($quotation, ['status' => $to]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function header(CreateQuotationData $data): array
    {
        return [
            'client_id' => $data->clientId,
            'quotation_number' => $data->quotationNumber,
            'issue_date' => $data->issueDate,
            'valid_until' => $data->validUntil,
            'currency' => $data->currency,
            'notes' => $data->notes,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function lines(CreateQuotationData $data): array
    {
        return array_map(fn (InvoiceLineData $line) => [
            'description' => $line->description,
            'quantity' => $line->quantity,
            'unit_price' => $line->unitPrice,
            'tax_rate' => $line->taxRate,
            'account_id' => $line->accountId,
        ], $data->lines);
    }
}
