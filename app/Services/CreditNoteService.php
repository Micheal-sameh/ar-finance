<?php

namespace App\Services;

use App\DTOs\CreateCreditNoteData;
use App\DTOs\CreateJournalEntryData;
use App\DTOs\JournalLineData;
use App\Enums\InvoiceStatus;
use App\Enums\JournalSourceType;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Repositories\Contracts\CreditNoteRepositoryInterface;
use App\Repositories\Contracts\InvoiceRepositoryInterface;
use App\Support\TenantContext;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * A credit note takes back all or part of a sent invoice: it reverses the
 * revenue and VAT that invoice posted and lowers what the client owes.
 * Crediting money already received would need a refund, which the app does
 * not do, so paid invoices are refused.
 */
class CreditNoteService
{
    public function __construct(
        private readonly CreditNoteRepositoryInterface $creditNotes,
        private readonly InvoiceRepositoryInterface $invoices,
        private readonly JournalService $journals,
    ) {}

    /**
     * @param  array{from?: string, to?: string, search?: string}  $filters
     */
    public function paginate(array $filters, bool $withTenantName, int $perPage = 25): LengthAwarePaginator
    {
        return $this->creditNotes->paginate($filters, $perPage)
            ->through(fn (CreditNote $creditNote) => [
                ...$creditNote->toArray(),
                'tenant_name' => $withTenantName ? $creditNote->tenant?->name : null,
            ]);
    }

    public function find(int $id): ?CreditNote
    {
        return $this->creditNotes->find($id);
    }

    public function suggestedNumber(): string
    {
        return 'CN-'.str_pad((string) ($this->creditNotes->count() + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * What the credit note form needs: what is left to credit on each line,
     * why nothing can be (if so), and whether a revaluation means an FX
     * account has to be chosen.
     *
     * @return array{blockedReason: ?string, needsFxAccount: bool, lines: array<int, array{invoice_line_id: int, description: string, tax_rate: float, subtotal: float, remaining: float, remaining_tax: float}>}
     */
    public function formData(Invoice $invoice): array
    {
        $invoice->load(['lines', 'creditNotes.lines', 'client']);
        $remaining = $this->remainingByLine($invoice);

        return [
            'blockedReason' => $this->blockedReason($invoice),
            'needsFxAccount' => $this->isRevalued($invoice),
            'lines' => $invoice->lines->map(fn (InvoiceLine $line) => [
                'invoice_line_id' => $line->id,
                'description' => $line->description,
                'tax_rate' => (float) $line->tax_rate,
                'subtotal' => $line->subtotal(),
                'remaining' => $remaining[$line->id]['amount'],
                'remaining_tax' => $remaining[$line->id]['tax'],
            ])->values()->all(),
        ];
    }

    /**
     * Posts Dr revenue, Dr VAT payable, Cr receivable, at the rate the
     * invoice posted at. Whatever uses up the last of a line (or of the
     * invoice) takes the exact remainder, so partial credits add up to the
     * invoice to the cent. If the invoice has been revalued since, the
     * receivable is cleared at its current rate and the difference goes to
     * the FX gain/loss account, as a payment does.
     */
    public function issue(Invoice $invoice, CreateCreditNoteData $data): CreditNote
    {
        return DB::transaction(function () use ($invoice, $data) {
            $invoice->lockAndRefresh();
            $invoice->load(['lines', 'creditNotes.lines', 'client']);

            if ($reason = $this->blockedReason($invoice)) {
                throw new RuntimeException($reason);
            }

            if ($data->issueDate < $invoice->issue_date->toDateString()) {
                throw new RuntimeException("A credit note can't be dated before invoice {$invoice->invoice_number} ({$invoice->issue_date->toDateString()}).");
            }

            $rate = (float) $invoice->exchange_rate;
            $remaining = $this->remainingByLine($invoice);
            $lines = [];

            foreach ($data->amounts as $invoiceLineId => $amount) {
                $line = $invoice->lines->firstWhere('id', $invoiceLineId);

                if ($line === null) {
                    throw new RuntimeException("That line is not on invoice {$invoice->invoice_number}.");
                }

                $left = $remaining[$line->id];
                $amount = round($amount, 2);

                if ($amount <= 0 || $amount > $left['amount']) {
                    throw new RuntimeException('Only '.number_format($left['amount'], 2)." {$invoice->currency} (before tax) is left to credit on \"{$line->description}\".");
                }

                $usesUpLine = $amount === $left['amount'];
                $tax = $usesUpLine ? $left['tax'] : min(round($amount * (float) $line->tax_rate / 100, 2), $left['tax']);

                $lines[] = [
                    'invoice_line_id' => $line->id,
                    'description' => $line->description,
                    'amount' => $amount,
                    'tax_rate' => $line->tax_rate,
                    'tax_amount' => $tax,
                    'base_amount' => $usesUpLine ? $left['base'] : min(round($amount * $rate, 2), $left['base']),
                    'account_id' => $line->account_id,
                ];

                $remaining[$line->id]['amount'] = round($left['amount'] - $amount, 2);
            }

            $fullyCredited = collect($remaining)->every(fn (array $left) => $left['amount'] <= 0);

            $subtotal = round(array_sum(array_column($lines, 'amount')), 2);
            $taxTotal = round(array_sum(array_column($lines, 'tax_amount')), 2);
            $total = round($subtotal + $taxTotal, 2);

            $baseSubtotal = round(array_sum(array_column($lines, 'base_amount')), 2);
            $baseTaxLeft = round(round($invoice->totalTax() * $rate, 2) - (float) $invoice->creditNotes->sum('base_tax'), 2);
            $baseTax = $fullyCredited ? $baseTaxLeft : min(round($taxTotal * $rate, 2), $baseTaxLeft);
            $reversedBase = round($baseSubtotal + $baseTax, 2);

            $receivableBase = match (true) {
                ! $this->isRevalued($invoice) => $reversedBase,
                // Rounding each piece at the revalued rate could strand a cent.
                $fullyCredited => $this->carriedReceivable($invoice),
                default => round($total * $invoice->bookedExchangeRate(), 2),
            };
            $fxDiff = round($receivableBase - $reversedBase, 2);

            if ($fxDiff !== 0.0 && ! $data->fxGainLossAccountId) {
                throw new RuntimeException("Invoice {$invoice->invoice_number} has been revalued since it was sent — an FX gain/loss account is required.");
            }

            $creditNote = $this->creditNotes->create([
                'tenant_id' => app(TenantContext::class)->id(),
                'invoice_id' => $invoice->id,
                'client_id' => $invoice->client_id,
                'credit_note_number' => $data->creditNoteNumber,
                'issue_date' => $data->issueDate,
                'reason' => $data->reason,
                'currency' => $invoice->currency,
                'exchange_rate' => $invoice->exchange_rate,
                'subtotal' => $subtotal,
                'tax_total' => $taxTotal,
                'total' => $total,
                'base_subtotal' => $baseSubtotal,
                'base_tax' => $baseTax,
                'base_total' => $receivableBase,
                'created_by' => auth()->id(),
            ], $lines);

            $this->post($invoice, $creditNote, $lines, $baseTax, $receivableBase, $fxDiff, $data->fxGainLossAccountId);

            if ($fullyCredited) {
                $this->invoices->updateStatus($invoice, InvoiceStatus::Credited->value);
            }

            return $creditNote;
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    private function post(Invoice $invoice, CreditNote $creditNote, array $lines, float $baseTax, float $receivableBase, float $fxDiff, ?int $fxAccountId): void
    {
        $journalLines = [];

        foreach ($lines as $line) {
            if ($line['base_amount'] > 0) {
                $journalLines[] = new JournalLineData(accountId: $line['account_id'], debit: $line['base_amount'], credit: 0, description: $line['description']);
            }
        }

        if ($baseTax > 0) {
            $journalLines[] = new JournalLineData(accountId: $invoice->tax_payable_account_id, debit: $baseTax, credit: 0, description: "Tax on credit note {$creditNote->credit_note_number}");
        }

        $journalLines[] = new JournalLineData(accountId: $invoice->receivable_account_id, debit: 0, credit: $receivableBase, description: "Credit note {$creditNote->credit_note_number}");

        if ($fxDiff !== 0.0) {
            // The receivable moved with the rate; undo that gain (debit) or loss (credit).
            $journalLines[] = new JournalLineData(accountId: $fxAccountId, debit: max($fxDiff, 0), credit: max(-$fxDiff, 0));
        }

        $this->journals->postJournalEntry(new CreateJournalEntryData(
            date: $creditNote->issue_date->toDateString(),
            description: "Credit note {$creditNote->credit_note_number} for invoice {$invoice->invoice_number} to {$invoice->client->name}",
            reference: $creditNote->credit_note_number,
            sourceType: JournalSourceType::CreditNote,
            sourceId: $creditNote->id,
            createdBy: auth()->id(),
            lines: $journalLines,
        ));
    }

    /**
     * What the ledger still holds in the receivable for an unpaid invoice:
     * what sending and revaluing it posted, less earlier credit notes.
     */
    private function carriedReceivable(Invoice $invoice): float
    {
        $posted = $this->journals->entriesForSource(JournalSourceType::Invoice, $invoice->id)
            ->concat($this->journals->entriesForSource(JournalSourceType::Revaluation, $invoice->id))
            ->flatMap(fn (JournalEntry $entry) => $entry->lines)
            ->where('account_id', $invoice->receivable_account_id)
            ->sum(fn (JournalLine $line) => (float) $line->debit - (float) $line->credit);

        return round($posted - (float) $invoice->creditNotes->sum('base_total'), 2);
    }

    private function blockedReason(Invoice $invoice): ?string
    {
        return match ($invoice->status) {
            InvoiceStatus::Sent, InvoiceStatus::Overdue => null,
            InvoiceStatus::Paid => "Invoice {$invoice->invoice_number} has already been paid. Crediting it would need a refund, which isn't supported yet.",
            InvoiceStatus::Credited => "Invoice {$invoice->invoice_number} has already been credited in full.",
            default => "Only a sent invoice can be credited. Invoice {$invoice->invoice_number} is {$invoice->status->value}.",
        };
    }

    private function isRevalued(Invoice $invoice): bool
    {
        return abs($invoice->bookedExchangeRate() - (float) $invoice->exchange_rate) > 0.0000001;
    }

    /**
     * @return array<int, array{amount: float, tax: float, base: float}> keyed by invoice line id
     */
    private function remainingByLine(Invoice $invoice): array
    {
        $credited = $invoice->creditNotes->flatMap->lines->groupBy('invoice_line_id');
        $rate = (float) $invoice->exchange_rate;

        return $invoice->lines->mapWithKeys(function (InvoiceLine $line) use ($credited, $rate) {
            $done = $credited->get($line->id) ?? collect();

            return [$line->id => [
                'amount' => round($line->subtotal() - (float) $done->sum('amount'), 2),
                'tax' => round($line->taxAmount() - (float) $done->sum('tax_amount'), 2),
                'base' => round(round($line->subtotal() * $rate, 2) - (float) $done->sum('base_amount'), 2),
            ]];
        })->all();
    }
}
