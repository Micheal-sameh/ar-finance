<?php

namespace App\Http\Controllers;

use App\Http\Requests\PeriodLock\SavePeriodLockRequest;
use App\Http\Requests\PeriodLock\ShowPeriodLockRequest;
use App\Services\PeriodLockService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class PeriodLockController extends Controller
{
    public function __construct(private readonly PeriodLockService $periodLock) {}

    public function show(ShowPeriodLockRequest $request): Response
    {
        return Inertia::render('Accounting/PeriodLock/Index', $this->periodLock->overview());
    }

    public function update(SavePeriodLockRequest $request): RedirectResponse
    {
        try {
            $this->periodLock->change($request->lockDate(), $request->user()->id);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $request->lockDate() === null ? 'The books are open again.' : "Books closed up to {$request->lockDate()}.");
    }
}
