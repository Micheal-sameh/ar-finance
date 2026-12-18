<?php

namespace App\Repositories\Contracts;

use App\Models\JournalEntry;
use App\Models\ReceiptBook;
use Illuminate\Database\Eloquent\Collection;

interface ReceiptBookRepositoryInterface
{
    public function create(int $tenantId, int $bookNumber, int $serialFrom, int $serialTo): ReceiptBook;

    public function update(ReceiptBook $book, int $bookNumber, int $serialFrom, int $serialTo): ReceiptBook;

    /**
     * @return Collection<int, ReceiptBook>
     */
    public function forTenant(int $tenantId): Collection;

    /**
     * Every service's books with the service loaded, in serial order.
     *
     * @return Collection<int, ReceiptBook>
     */
    public function allWithTenant(): Collection;

    /**
     * The service's journal entries that carry a receipt number.
     *
     * @return Collection<int, JournalEntry>
     */
    public function entriesWithReceiptNumber(int $tenantId): Collection;

    /**
     * The book (of any service) whose range contains this serial.
     */
    public function findBySerial(int $serial): ?ReceiptBook;

    /**
     * Every receipt number written on a journal entry, grouped by service.
     *
     * @return Collection<int, \Illuminate\Support\Collection<int, string>>
     */
    public function receiptNumbersByTenant(): \Illuminate\Support\Collection;

    public function delete(ReceiptBook $book): void;

    /**
     * Another book (any service) already printed with this number.
     */
    public function bookNumberTaken(int $bookNumber, ?int $exceptId = null): bool;

    /**
     * The book (any service) whose serial range intersects the given one,
     * locked for the surrounding transaction.
     */
    public function findOverlappingForUpdate(int $serialFrom, int $serialTo, ?int $exceptId = null): ?ReceiptBook;
}
