<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsExcel;
use App\Http\Requests\Expenses\MarkExpensePaidRequest;
use App\Http\Requests\Expenses\StoreExpenseRequest;
use App\Models\Expense;
use App\Services\AttachmentService;
use App\Services\ExpenseService;
use App\Services\GlMappingService;
use App\Services\VendorService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpenseController extends Controller
{
    use ExportsExcel;

    public function __construct(
        private readonly ExpenseService $expenses,
        private readonly VendorService $vendors,
        private readonly GlMappingService $glMapping,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Expense::class);

        $viewingAllTenants = $this->tenantContext->isViewingAllTenants();

        $expenses = $this->expenses->paginate($request->only(['status', 'from', 'to', 'search']))
            ->through(fn (Expense $expense) => [
                ...$expense->toArray(),
                'tenant_name' => $viewingAllTenants ? $expense->tenant?->name : null,
            ]);

        return Inertia::render('Purchases/Expenses/Index', [
            'expenses' => $expenses,
            'filters' => $request->only(['status', 'from', 'to', 'search']),
            'viewingAllTenants' => $viewingAllTenants,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', Expense::class);

        $expenses = $this->expenses->paginate($request->only(['status', 'from', 'to', 'search']), $this->exportMaxRows());

        $rows = collect($expenses->items())->map(fn (Expense $expense) => [
            $expense->date->toDateString(),
            $expense->description,
            $expense->account?->name,
            $expense->vendor?->name,
            $expense->status->value,
            (float) $expense->amount,
        ]);

        return $this->exportXlsx('expenses.xlsx', ['Date', 'Description', 'Category', 'Vendor', 'Status', 'Amount'], $rows);
    }

    public function create(): Response
    {
        $this->authorize('create', Expense::class);

        return Inertia::render('Purchases/Expenses/Create', [
            'vendors' => $this->vendors->all(),
            'glDefaults' => $this->glMapping->defaults(),
        ]);
    }

    public function show(Expense $expense, AttachmentService $attachments): Response
    {
        $this->authorize('view', $expense);

        return Inertia::render('Purchases/Expenses/Show', [
            'expense' => $this->expenses->find($expense->id),
            'attachments' => $attachments->panel($expense),
        ]);
    }

    public function store(StoreExpenseRequest $request): RedirectResponse
    {
        $expense = $this->expenses->create($request->toDto());

        return redirect()->route('expenses.show', $expense)->with('success', 'Expense recorded — pending approval.');
    }

    public function approve(Expense $expense): RedirectResponse
    {
        $this->authorize('manage', $expense);

        try {
            $this->expenses->approve($expense);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Expense approved and posted to the ledger.');
    }

    public function markPaid(MarkExpensePaidRequest $request, Expense $expense): RedirectResponse
    {
        try {
            $this->expenses->markPaid($expense, (int) $request->validated('payment_account_id'));
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Expense marked as paid.');
    }
}
