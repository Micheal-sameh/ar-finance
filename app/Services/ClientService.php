<?php

namespace App\Services;

use App\DTOs\CreateClientData;
use App\Enums\InvoiceStatus;
use App\Models\Client;
use App\Models\Invoice;
use App\Repositories\Contracts\ClientRepositoryInterface;
use App\Repositories\Contracts\CreditNoteRepositoryInterface;
use App\Repositories\Contracts\QuotationRepositoryInterface;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use RuntimeException;

/**
 * @phpstan-type ClientSummary array{invoice_count: int, total_invoiced: float, total_credited: float, total_paid: float, outstanding: float}
 */
class ClientService
{
    public function __construct(
        private readonly ClientRepositoryInterface $clients,
        private readonly CreditNoteRepositoryInterface $creditNotes,
        private readonly QuotationRepositoryInterface $quotations,
    ) {}

    public function paginate(array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        return $this->clients->paginate($filters, $perPage);
    }

    public function all(): Collection
    {
        return $this->clients->all();
    }

    public function create(CreateClientData $data): Client
    {
        return $this->clients->create([
            'tenant_id' => app(TenantContext::class)->id(),
            'name' => $data->name,
            'email' => $data->email,
            'phone' => $data->phone,
            'tax_number' => $data->taxNumber,
            'address' => $data->address,
            'currency' => $data->currency,
        ]);
    }

    public function update(Client $client, CreateClientData $data): Client
    {
        return $this->clients->update($client, [
            'name' => $data->name,
            'email' => $data->email,
            'phone' => $data->phone,
            'tax_number' => $data->taxNumber,
            'address' => $data->address,
            'currency' => $data->currency,
        ]);
    }

    /**
     * @return Collection<int, Invoice>
     */
    public function invoiceHistory(Client $client): Collection
    {
        return $client->invoices()
            ->with(['lines', 'receivableAccount', 'creditNotes'])
            ->orderByDesc('issue_date')
            ->orderByDesc('id')
            ->get();
    }

    public function creditNoteHistory(Client $client): Collection
    {
        return $this->creditNotes->forClient($client);
    }

    /**
     * @param  Collection<int, Invoice>  $invoices
     * @return ClientSummary
     */
    public function summarize(Collection $invoices): array
    {
        $billed = $invoices->whereIn('status', [InvoiceStatus::Sent, InvoiceStatus::Paid, InvoiceStatus::Overdue, InvoiceStatus::Credited]);
        $paid = $invoices->where('status', InvoiceStatus::Paid);
        $outstanding = $invoices->whereIn('status', [InvoiceStatus::Sent, InvoiceStatus::Overdue]);

        return [
            'invoice_count' => $invoices->count(),
            'total_invoiced' => round($billed->sum(fn (Invoice $invoice) => $invoice->netTotal()), 2),
            'total_credited' => round($billed->sum(fn (Invoice $invoice) => $invoice->creditedTotal()), 2),
            'total_paid' => round($paid->sum(fn (Invoice $invoice) => $invoice->netTotal()), 2),
            'outstanding' => round($outstanding->sum(fn (Invoice $invoice) => $invoice->netTotal()), 2),
        ];
    }

    public function delete(Client $client): void
    {
        if ($this->clients->hasInvoices($client)) {
            throw new RuntimeException("Client {$client->name} cannot be deleted: it has invoices on file.");
        }

        if ($this->quotations->existsForClient($client)) {
            throw new RuntimeException("Client {$client->name} cannot be deleted: it has quotations on file.");
        }

        $this->clients->delete($client);
    }
}
