<?php

namespace App\Http\Controllers;

use App\Exceptions\UnbalancedJournalEntryException;
use App\Http\Controllers\Concerns\ExportsExcel;
use App\Http\Requests\Journals\StoreJournalEntryRequest;
use App\Models\JournalEntry;
use App\Models\User;
use App\Services\AttachmentService;
use App\Services\ExchangeRateService;
use App\Services\JournalImportService;
use App\Services\JournalService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class JournalEntryController extends Controller
{
    use ExportsExcel;

    public function __construct(
        private readonly JournalService $journals,
    ) {}

    public function index(Request $request, JournalImportService $imports): Response
    {
        $this->authorize('viewAny', JournalEntry::class);

        $viewingAllTenants = app(TenantContext::class)->isViewingAllTenants();

        $entries = $this->journals->paginate($request->only(['source_type', 'created_by', 'from', 'to', 'search']))
            ->through(fn (JournalEntry $entry) => [
                ...$entry->toArray(),
                'tenant_name' => $viewingAllTenants ? $entry->tenant?->name : null,
            ]);

        return Inertia::render('Accounting/Journals/Index', [
            'entries' => $entries,
            'filters' => $request->only(['source_type', 'created_by', 'from', 'to', 'search']),
            'authorOptions' => $viewingAllTenants
                ? []
                : User::query()->where('tenant_id', app(TenantContext::class)->id())->orderBy('name')->get(['id', 'name']),
            'viewingAllTenants' => $viewingAllTenants,
            'importTenants' => $viewingAllTenants ? $imports->targetTenants() : [],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', JournalEntry::class);

        $entries = $this->journals->paginate($request->only(['source_type', 'created_by', 'from', 'to', 'search']), $this->exportMaxRows());

        $rows = collect($entries->items())->map(fn (JournalEntry $entry) => [
            $entry->date->toDateString(),
            $entry->description,
            $entry->reference,
            $entry->receipt_number,
            $entry->source_type->value,
            (float) $entry->lines->sum('debit'),
        ]);

        return $this->exportXlsx('journal-entries.xlsx', ['Date', 'Description', 'Reference', 'Receipt number', 'Source', 'Amount'], $rows);
    }

    public function create(): Response
    {
        $this->authorize('create', JournalEntry::class);

        return Inertia::render('Accounting/Journals/Create', [
            'baseCurrency' => app(TenantContext::class)->tenant()?->base_currency ?? 'EGP',
        ]);
    }

    /**
     * The Central Bank rate the new-entry form pre-fills for a foreign line.
     * Null when none is available, so the user types it.
     */
    public function exchangeRate(Request $request, ExchangeRateService $rates): JsonResponse
    {
        $this->authorize('create', JournalEntry::class);

        $data = $request->validate([
            'currency' => ['required', 'string', 'size:3'],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        return response()->json(['rate' => $rates->rateFor($data['currency'], $data['date'])]);
    }

    public function show(JournalEntry $journal, AttachmentService $attachments): Response
    {
        $this->authorize('view', $journal);

        return Inertia::render('Accounting/Journals/Show', [
            'entry' => $this->journals->find($journal->id),
            'attachments' => $attachments->panel($journal),
        ]);
    }

    public function store(StoreJournalEntryRequest $request): RedirectResponse
    {
        try {
            $entry = $this->journals->postJournalEntry($request->toDto());
        } catch (UnbalancedJournalEntryException $e) {
            return back()->withErrors(['lines' => $e->getMessage()])->withInput();
        }

        return redirect()->route('journals.show', $entry)->with('success', 'Journal entry posted.');
    }
}
