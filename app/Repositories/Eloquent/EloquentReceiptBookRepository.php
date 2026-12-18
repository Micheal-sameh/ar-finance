<?php

namespace App\Repositories\Eloquent;

use App\Models\JournalEntry;
use App\Models\ReceiptBook;
use App\Repositories\Contracts\ReceiptBookRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class EloquentReceiptBookRepository implements ReceiptBookRepositoryInterface
{
    public function create(int $tenantId, int $bookNumber, int $serialFrom, int $serialTo): ReceiptBook
    {
        return ReceiptBook::create([
            'tenant_id' => $tenantId,
            'book_number' => $bookNumber,
            'serial_from' => $serialFrom,
            'serial_to' => $serialTo,
        ]);
    }

    public function update(ReceiptBook $book, int $bookNumber, int $serialFrom, int $serialTo): ReceiptBook
    {
        $book->update([
            'book_number' => $bookNumber,
            'serial_from' => $serialFrom,
            'serial_to' => $serialTo,
        ]);

        return $book;
    }

    public function forTenant(int $tenantId): Collection
    {
        return ReceiptBook::query()->where('tenant_id', $tenantId)->orderBy('serial_from')->get();
    }

    public function allWithTenant(): Collection
    {
        return ReceiptBook::query()->with('tenant:id,name')->orderBy('serial_from')->get();
    }

    public function entriesWithReceiptNumber(int $tenantId): Collection
    {
        return JournalEntry::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('receipt_number')
            ->orderBy('date')
            ->orderBy('id')
            ->with('createdBy:id,name')
            ->withSum('lines as amount', 'debit')
            ->get(['id', 'date', 'description', 'reference', 'receipt_number', 'created_by']);
    }

    public function findBySerial(int $serial): ?ReceiptBook
    {
        return ReceiptBook::query()->where('serial_from', '<=', $serial)->where('serial_to', '>=', $serial)->first();
    }

    public function receiptNumbersByTenant(): \Illuminate\Support\Collection
    {
        return JournalEntry::query()
            ->withoutGlobalScopes()
            ->whereNotNull('receipt_number')
            ->get(['tenant_id', 'receipt_number'])
            ->groupBy('tenant_id')
            ->map(fn ($entries) => $entries->pluck('receipt_number'));
    }

    public function delete(ReceiptBook $book): void
    {
        $book->delete();
    }

    public function bookNumberTaken(int $bookNumber, ?int $exceptId = null): bool
    {
        return ReceiptBook::query()
            ->where('book_number', $bookNumber)
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->lockForUpdate()
            ->exists();
    }

    public function findOverlappingForUpdate(int $serialFrom, int $serialTo, ?int $exceptId = null): ?ReceiptBook
    {
        return ReceiptBook::query()
            ->where('serial_from', '<=', $serialTo)
            ->where('serial_to', '>=', $serialFrom)
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->lockForUpdate()
            ->first();
    }
}
