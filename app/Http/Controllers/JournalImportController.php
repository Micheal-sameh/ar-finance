<?php

namespace App\Http\Controllers;

use App\Exceptions\JournalImportException;
use App\Http\Requests\Journals\ConfirmJournalImportRequest;
use App\Http\Requests\Journals\ImportJournalEntriesRequest;
use App\Http\Requests\Journals\ShowJournalImportRequest;
use App\Models\JournalEntry;
use App\Models\JournalImport;
use App\Services\JournalImportService;
use App\Support\Excel\JournalImportTemplate;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class JournalImportController extends Controller
{
    public function __construct(
        private readonly JournalImportService $imports,
    ) {}

    public function template(): StreamedResponse
    {
        $this->authorize('create', JournalEntry::class);

        return JournalImportTemplate::download();
    }

    public function store(ImportJournalEntriesRequest $request): RedirectResponse
    {
        try {
            $import = $this->imports->preview($request->rows(), $request->user()->id, $request->tenantId());
        } catch (JournalImportException $e) {
            return back()->withErrors(['file' => implode("\n", $e->rowErrors())]);
        }

        return redirect()->route('journals.import.show', $import);
    }

    public function show(ShowJournalImportRequest $request, JournalImport $journalImport): Response
    {
        return Inertia::render('Accounting/Journals/ImportPreview', [
            'import' => $this->imports->present($journalImport),
        ]);
    }

    public function confirm(ConfirmJournalImportRequest $request, JournalImport $journalImport): RedirectResponse
    {
        try {
            $this->imports->start($journalImport);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('journals.import.show', $journalImport);
    }
}
