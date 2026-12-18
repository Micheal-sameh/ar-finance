<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReceiptBooks\ListReceiptBooksRequest;
use App\Http\Requests\ReceiptBooks\ShowReceiptBookRequest;
use App\Models\ReceiptBook;
use App\Services\ReceiptBookService;
use Inertia\Inertia;
use Inertia\Response;

class ReceiptBookController extends Controller
{
    public function __construct(
        private readonly ReceiptBookService $books,
    ) {}

    public function index(ListReceiptBooksRequest $request): Response
    {
        return Inertia::render('Settings/ReceiptBooks/Index', [
            'books' => $this->books->forCurrentTenant($request->filters()),
            'filters' => $request->filters(),
        ]);
    }

    public function show(ShowReceiptBookRequest $request, ReceiptBook $receiptBook): Response
    {
        return Inertia::render('Settings/ReceiptBooks/Show', $this->books->detailsForCurrentTenant($receiptBook, $request->filters()));
    }
}
