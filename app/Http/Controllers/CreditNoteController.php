<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\GeneratesPdf;
use App\Http\Requests\CreditNotes\CreateCreditNoteRequest;
use App\Http\Requests\CreditNotes\ListCreditNotesRequest;
use App\Http\Requests\CreditNotes\StoreCreditNoteRequest;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Services\CreditNoteService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CreditNoteController extends Controller
{
    use GeneratesPdf;

    public function __construct(
        private readonly CreditNoteService $creditNotes,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(ListCreditNotesRequest $request): Response
    {
        $viewingAllTenants = $this->tenantContext->isViewingAllTenants();

        return Inertia::render('Sales/CreditNotes/Index', [
            'creditNotes' => $this->creditNotes->paginate($request->filters(), $viewingAllTenants),
            'filters' => $request->filters(),
            'viewingAllTenants' => $viewingAllTenants,
        ]);
    }

    public function create(CreateCreditNoteRequest $request, Invoice $invoice): Response
    {
        return Inertia::render('Sales/CreditNotes/Create', [
            ...$this->creditNotes->formData($invoice),
            'invoice' => $invoice,
            'suggestedNumber' => $this->creditNotes->suggestedNumber(),
        ]);
    }

    public function store(StoreCreditNoteRequest $request, Invoice $invoice): RedirectResponse
    {
        try {
            $creditNote = $this->creditNotes->issue($invoice, $request->toDto());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('credit-notes.show', $creditNote)->with('success', 'Credit note issued and posted to the ledger.');
    }

    public function show(CreditNote $creditNote): Response
    {
        $this->authorize('view', $creditNote);

        return Inertia::render('Sales/CreditNotes/Show', [
            'creditNote' => $this->creditNotes->find($creditNote->id),
        ]);
    }

    public function pdf(CreditNote $creditNote): StreamedResponse
    {
        $this->authorize('view', $creditNote);

        return $this->downloadPdf(
            "{$creditNote->credit_note_number}.pdf",
            'pdf.credit-note',
            ['creditNote' => $this->creditNotes->find($creditNote->id)],
        );
    }
}
