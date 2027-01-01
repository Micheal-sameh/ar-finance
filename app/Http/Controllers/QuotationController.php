<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\GeneratesPdf;
use App\Http\Requests\Quotations\AcceptQuotationRequest;
use App\Http\Requests\Quotations\ConvertQuotationRequest;
use App\Http\Requests\Quotations\DeclineQuotationRequest;
use App\Http\Requests\Quotations\ListQuotationsRequest;
use App\Http\Requests\Quotations\SendQuotationRequest;
use App\Http\Requests\Quotations\StoreQuotationRequest;
use App\Http\Requests\Quotations\UpdateQuotationRequest;
use App\Models\Quotation;
use App\Services\ClientService;
use App\Services\ExchangeRateService;
use App\Services\GlMappingService;
use App\Services\QuotationService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QuotationController extends Controller
{
    use GeneratesPdf;

    public function __construct(
        private readonly QuotationService $quotations,
        private readonly ClientService $clients,
        private readonly ExchangeRateService $exchangeRates,
        private readonly GlMappingService $glMapping,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(ListQuotationsRequest $request): Response
    {
        $viewingAllTenants = $this->tenantContext->isViewingAllTenants();

        return Inertia::render('Sales/Quotations/Index', [
            'quotations' => $this->quotations->paginate($request->filters(), $viewingAllTenants),
            'filters' => $request->filters(),
            'statusCounts' => $this->quotations->statusCounts(),
            'viewingAllTenants' => $viewingAllTenants,
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Quotation::class);

        return $this->form(null);
    }

    public function edit(Quotation $quotation): Response
    {
        $this->authorize('update', $quotation);

        return $this->form($this->quotations->find($quotation->id));
    }

    public function store(StoreQuotationRequest $request): RedirectResponse
    {
        $quotation = $this->quotations->create($request->toDto());

        return redirect()->route('quotations.show', $quotation)->with('success', 'Quotation saved as draft.');
    }

    public function update(UpdateQuotationRequest $request, Quotation $quotation): RedirectResponse
    {
        try {
            $this->quotations->update($quotation, $request->toDto());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('quotations.show', $quotation)->with('success', 'Quotation updated.');
    }

    public function show(Quotation $quotation): Response
    {
        $this->authorize('view', $quotation);

        return Inertia::render('Sales/Quotations/Show', [
            'quotation' => $this->quotations->find($quotation->id),
            'baseCurrency' => $this->exchangeRates->baseCurrency(),
            'glDefaults' => $this->glMapping->defaults(),
        ]);
    }

    public function send(SendQuotationRequest $request, Quotation $quotation): RedirectResponse
    {
        try {
            $this->quotations->send($quotation);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Quotation marked as sent.');
    }

    public function accept(AcceptQuotationRequest $request, Quotation $quotation): RedirectResponse
    {
        try {
            $this->quotations->accept($quotation);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Quotation accepted.');
    }

    public function decline(DeclineQuotationRequest $request, Quotation $quotation): RedirectResponse
    {
        try {
            $this->quotations->decline($quotation);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Quotation declined.');
    }

    public function convert(ConvertQuotationRequest $request, Quotation $quotation): RedirectResponse
    {
        try {
            $invoice = $this->quotations->convertToInvoice($quotation, $request->toDto());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('invoices.show', $invoice)->with('success', 'Draft invoice created from the quotation — send it to post it.');
    }

    public function pdf(Quotation $quotation): StreamedResponse
    {
        $this->authorize('view', $quotation);

        return $this->downloadPdf(
            "{$quotation->quotation_number}.pdf",
            'pdf.quotation',
            ['quotation' => $this->quotations->find($quotation->id)],
        );
    }

    private function form(?Quotation $quotation): Response
    {
        return Inertia::render('Sales/Quotations/Form', [
            'quotation' => $quotation,
            'clients' => $this->clients->all(),
            'baseCurrency' => $this->exchangeRates->baseCurrency(),
            'currencyOptions' => $this->exchangeRates->currencyOptions(),
            'glDefaults' => $this->glMapping->defaults(),
        ]);
    }
}
