<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenants\DeleteReceiptBookRequest;
use App\Http\Requests\Tenants\ListReceiptBooksRequest;
use App\Http\Requests\Tenants\ShowReceiptBookRequest;
use App\Http\Requests\Tenants\StoreReceiptBookRequest;
use App\Http\Requests\Tenants\UpdateReceiptBookRequest;
use App\Models\ReceiptBook;
use App\Models\Tenant;
use App\Services\ReceiptBookService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class ReceiptBookController extends Controller
{
    public function __construct(
        private readonly ReceiptBookService $books,
    ) {}

    public function index(ListReceiptBooksRequest $request): Response
    {
        $this->authorize('manage', Tenant::class);

        return Inertia::render('Platform/ReceiptBooks/Index', [
            'books' => $this->books->all($request->filters()),
            'filters' => $request->filters(),
            'services' => $this->books->serviceOptions(),
        ]);
    }

    public function show(ShowReceiptBookRequest $request, ReceiptBook $receiptBook): Response
    {
        $this->authorize('manage', Tenant::class);

        return Inertia::render('Platform/ReceiptBooks/Show', $this->books->details($receiptBook, $request->filters()));
    }

    public function store(StoreReceiptBookRequest $request, Tenant $tenant): RedirectResponse
    {
        $this->authorize('manage', Tenant::class);

        try {
            $this->books->create($tenant, $request->toDto());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage())->withErrors(['receipt_book' => $e->getMessage()]);
        }

        return back()->with('success', "Receipt book added to {$tenant->name}.");
    }

    public function update(UpdateReceiptBookRequest $request, Tenant $tenant, ReceiptBook $receiptBook): RedirectResponse
    {
        $this->authorize('manage', Tenant::class);

        try {
            $this->books->update($receiptBook, $request->toDto());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage())->withErrors(['receipt_book' => $e->getMessage()]);
        }

        return back()->with('success', 'Receipt book updated.');
    }

    public function destroy(DeleteReceiptBookRequest $request, Tenant $tenant, ReceiptBook $receiptBook): RedirectResponse
    {
        $this->authorize('manage', Tenant::class);

        $this->books->delete($receiptBook);

        return back()->with('success', 'Receipt book removed.');
    }
}
