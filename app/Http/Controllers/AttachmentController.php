<?php

namespace App\Http\Controllers;

use App\Http\Requests\Attachments\DeleteAttachmentRequest;
use App\Http\Requests\Attachments\DownloadAttachmentRequest;
use App\Http\Requests\Attachments\StoreAttachmentRequest;
use App\Models\Attachment;
use App\Models\Bill;
use App\Models\Expense;
use App\Models\JournalEntry;
use App\Services\AttachmentService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    public function __construct(private readonly AttachmentService $attachments) {}

    public function storeForJournal(StoreAttachmentRequest $request, JournalEntry $journal): RedirectResponse
    {
        return $this->store($request, $journal);
    }

    public function storeForBill(StoreAttachmentRequest $request, Bill $bill): RedirectResponse
    {
        return $this->store($request, $bill);
    }

    public function storeForExpense(StoreAttachmentRequest $request, Expense $expense): RedirectResponse
    {
        return $this->store($request, $expense);
    }

    public function show(DownloadAttachmentRequest $request, Attachment $attachment): StreamedResponse
    {
        try {
            return $this->attachments->download($attachment, $request->asDownload());
        } catch (RuntimeException $e) {
            abort(404, $e->getMessage());
        }
    }

    public function destroy(DeleteAttachmentRequest $request, Attachment $attachment): RedirectResponse
    {
        $this->attachments->delete($attachment);

        return back()->with('success', 'Attachment removed.');
    }

    private function store(StoreAttachmentRequest $request, Model $record): RedirectResponse
    {
        try {
            $this->attachments->attach($record, $request->attachment(), $request->user()->id);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'File attached.');
    }
}
