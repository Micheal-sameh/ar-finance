<?php

namespace App\Http\Controllers;

use App\Http\Requests\RecurringJournals\ListRecurringJournalsRequest;
use App\Http\Requests\RecurringJournals\ManageRecurringJournalRequest;
use App\Http\Requests\RecurringJournals\StoreRecurringJournalRequest;
use App\Http\Requests\RecurringJournals\UpdateRecurringJournalRequest;
use App\Models\RecurringJournal;
use App\Services\RecurringJournalService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class RecurringJournalController extends Controller
{
    public function __construct(
        private readonly RecurringJournalService $recurring,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(ListRecurringJournalsRequest $request): Response
    {
        return Inertia::render('Accounting/Recurring/Index', [
            'templates' => $this->recurring->paginate(),
        ]);
    }

    public function create(ManageRecurringJournalRequest $request): Response
    {
        return $this->form(null);
    }

    public function edit(ManageRecurringJournalRequest $request, RecurringJournal $recurringJournal): Response
    {
        return $this->form($this->recurring->formData($recurringJournal));
    }

    public function store(StoreRecurringJournalRequest $request): RedirectResponse
    {
        try {
            $this->recurring->create($request->recurringData(), $request->user()->id);
        } catch (RuntimeException $e) {
            return back()->withErrors(['lines' => $e->getMessage()])->withInput();
        }

        return redirect()->route('recurring-journals.index')->with('success', 'Recurring entry saved.');
    }

    public function update(UpdateRecurringJournalRequest $request, RecurringJournal $recurringJournal): RedirectResponse
    {
        try {
            $this->recurring->update($recurringJournal, $request->recurringData());
        } catch (RuntimeException $e) {
            return back()->withErrors(['lines' => $e->getMessage()])->withInput();
        }

        return redirect()->route('recurring-journals.index')->with('success', 'Recurring entry updated.');
    }

    public function pause(ManageRecurringJournalRequest $request, RecurringJournal $recurringJournal): RedirectResponse
    {
        $this->recurring->setActive($recurringJournal, false);

        return back()->with('success', 'Recurring entry paused.');
    }

    public function resume(ManageRecurringJournalRequest $request, RecurringJournal $recurringJournal): RedirectResponse
    {
        $this->recurring->setActive($recurringJournal, true);

        return back()->with('success', 'Recurring entry resumed.');
    }

    public function destroy(ManageRecurringJournalRequest $request, RecurringJournal $recurringJournal): RedirectResponse
    {
        $this->recurring->delete($recurringJournal);

        return back()->with('success', 'Recurring entry deleted. Entries already posted stay in the ledger.');
    }

    /**
     * @param  array<string, mixed>|null  $template
     */
    private function form(?array $template): Response
    {
        return Inertia::render('Accounting/Recurring/Form', [
            'template' => $template,
            'baseCurrency' => $this->tenantContext->tenant()?->base_currency ?? 'EGP',
        ]);
    }
}
