<?php

namespace App\Services;

use App\DTOs\ReceiptBookData;
use App\Models\ReceiptBook;
use App\Models\Tenant;
use App\Repositories\Contracts\ReceiptBookRepositoryInterface;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ReceiptBookService
{
    private const DETAILS_PER_PAGE = 100;

    public function __construct(
        private readonly ReceiptBookRepositoryInterface $books,
    ) {}

    public function create(Tenant $tenant, ReceiptBookData $data): ReceiptBook
    {
        return DB::transaction(function () use ($tenant, $data) {
            $this->assertAvailable($data);

            return $this->books->create($tenant->id, $data->bookNumber, $data->serialFrom, $data->serialTo);
        });
    }

    public function update(ReceiptBook $book, ReceiptBookData $data): ReceiptBook
    {
        return DB::transaction(function () use ($book, $data) {
            $this->assertAvailable($data, $book->id);

            return $this->books->update($book, $data->bookNumber, $data->serialFrom, $data->serialTo);
        });
    }

    /**
     * The books given to the service the user is working in, with how many of
     * their serials are used.
     *
     * @param  array{search?: ?string, status?: ?string, service?: ?int}  $filters
     * @return array<int, array<string, mixed>>
     */
    public function forCurrentTenant(array $filters = []): array
    {
        $tenantId = (int) app(TenantContext::class)->id();

        return $this->withUsage($this->books->forTenant($tenantId), $filters);
    }

    /**
     * Every service's books, with how many of their serials are used.
     *
     * @param  array{search?: ?string, status?: ?string, service?: ?int}  $filters
     * @return array<int, array<string, mixed>>
     */
    public function all(array $filters = []): array
    {
        return $this->withUsage($this->books->allWithTenant(), $filters);
    }

    /**
     * @param  Collection<int, ReceiptBook>  $books
     * @param  array{search?: ?string, status?: ?string, service?: ?int}  $filters
     * @return array<int, array<string, mixed>>
     */
    private function withUsage(Collection $books, array $filters): array
    {
        $numbersByTenant = $this->books->receiptNumbersByTenant();
        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));

        return $books
            ->when($filters['service'] ?? null, fn ($books, $service) => $books->where('tenant_id', $service))
            ->map(function (ReceiptBook $book) use ($numbersByTenant) {
                $used = ($numbersByTenant->get($book->tenant_id) ?? collect())
                    ->map(fn (string $number) => trim($number))
                    ->filter(fn (string $number) => ctype_digit($number) && (int) $number >= $book->serial_from && (int) $number <= $book->serial_to)
                    ->map(fn (string $number) => (int) $number)
                    ->unique()
                    ->count();

                return [
                    'id' => $book->id,
                    'tenant_id' => $book->tenant_id,
                    'tenant' => $book->relationLoaded('tenant') && $book->tenant ? ['id' => $book->tenant->id, 'name' => $book->tenant->name] : null,
                    'book_number' => $book->book_number,
                    'serial_from' => $book->serial_from,
                    'serial_to' => $book->serial_to,
                    'total' => $book->serialCount(),
                    'used' => $used,
                    'unused' => $book->serialCount() - $used,
                ];
            })
            ->filter(fn (array $row) => match ($filters['status'] ?? null) {
                'has_unused' => $row['unused'] > 0,
                'fully_used' => $row['unused'] === 0,
                'none_used' => $row['used'] === 0,
                default => true,
            })
            ->filter(function (array $row) use ($search) {
                if ($search === '') {
                    return true;
                }

                return str_contains(mb_strtolower((string) ($row['tenant']['name'] ?? '')), $search)
                    || str_contains((string) $row['book_number'], $search)
                    || (ctype_digit($search) && (int) $search >= $row['serial_from'] && (int) $search <= $row['serial_to']);
            })
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, Tenant>
     */
    public function serviceOptions(): Collection
    {
        return Tenant::query()->orderBy('name')->get(['id', 'name']);
    }

    /**
     * One book in detail: a usage summary, and every serial in its range
     * marked used (a journal entry of the service carries that number as its
     * receipt number) or unused, with the entries that used it.
     *
     * @param  array{status?: ?string, search?: ?string, from?: ?string, to?: ?string, page?: int}  $filters
     * @return array<string, mixed>
     */
    public function details(ReceiptBook $book, array $filters = []): array
    {
        $status = $filters['status'] ?? null;
        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;

        $entries = $this->books->entriesWithReceiptNumber($book->tenant_id)
            ->filter(fn ($entry) => ctype_digit(trim($entry->receipt_number)))
            ->filter(fn ($entry) => (int) trim($entry->receipt_number) >= $book->serial_from && (int) trim($entry->receipt_number) <= $book->serial_to);
        $entriesBySerial = $entries->groupBy(fn ($entry) => (int) trim($entry->receipt_number));

        $used = $entriesBySerial->count();
        $nextUnused = null;

        for ($serial = $book->serial_from; $serial <= $book->serial_to; $serial++) {
            if (! $entriesBySerial->has($serial)) {
                $nextUnused = $serial;
                break;
            }
        }

        $serials = collect(range($book->serial_from, $book->serial_to))
            ->when($status === 'used', fn ($serials) => $serials->filter(fn (int $serial) => $entriesBySerial->has($serial)))
            ->when($status === 'unused', fn ($serials) => $serials->reject(fn (int $serial) => $entriesBySerial->has($serial)))
            ->when($from || $to, fn ($serials) => $serials->filter(fn (int $serial) => ($entriesBySerial->get($serial) ?? collect())
                ->contains(fn ($entry) => (! $from || $entry->date->toDateString() >= $from) && (! $to || $entry->date->toDateString() <= $to))))
            ->when($search !== '', fn ($serials) => $serials->filter(fn (int $serial) => str_contains((string) $serial, $search)
                || ($entriesBySerial->get($serial) ?? collect())->contains(fn ($entry) => str_contains(mb_strtolower($entry->reference.' '.$entry->description), $search))))
            ->values();

        $lastPage = max(1, (int) ceil($serials->count() / self::DETAILS_PER_PAGE));
        $page = min(max((int) ($filters['page'] ?? 1), 1), $lastPage);

        return [
            'book' => [
                'id' => $book->id,
                'tenant_id' => $book->tenant_id,
                'tenant_name' => $book->tenant()->value('name'),
                'book_number' => $book->book_number,
                'serial_from' => $book->serial_from,
                'serial_to' => $book->serial_to,
            ],
            'summary' => [
                'total' => $book->serialCount(),
                'used' => $used,
                'unused' => $book->serialCount() - $used,
                'percent_used' => round($used / $book->serialCount() * 100, 1),
                'next_unused' => $nextUnused,
                'last_used_date' => $entries->max(fn ($entry) => $entry->date->toDateString()),
                'reused' => $entriesBySerial->filter(fn ($serialEntries) => $serialEntries->count() > 1)->count(),
            ],
            'rows' => $serials->forPage($page, self::DETAILS_PER_PAGE)->map(fn (int $serial) => [
                'serial' => $serial,
                'used' => $entriesBySerial->has($serial),
                'entries' => ($entriesBySerial->get($serial) ?? collect())->map(fn ($entry) => [
                    'id' => $entry->id,
                    'date' => $entry->date->toDateString(),
                    'description' => $entry->description,
                    'reference' => $entry->reference,
                    'amount' => (float) $entry->amount,
                    'posted_by' => $entry->createdBy?->name,
                ])->values()->all(),
            ])->values()->all(),
            'matching' => $serials->count(),
            'page' => $page,
            'last_page' => $lastPage,
            'filters' => ['status' => $status, 'search' => $filters['search'] ?? null, 'from' => $from, 'to' => $to],
        ];
    }

    /**
     * Same as details(), for a book of the service the user is working in;
     * another service's book is not found.
     *
     * @param  array{status?: ?string, search?: ?string, from?: ?string, to?: ?string, page?: int}  $filters
     * @return array<string, mixed>
     */
    public function detailsForCurrentTenant(ReceiptBook $book, array $filters = []): array
    {
        if ($book->tenant_id !== app(TenantContext::class)->id()) {
            throw (new ModelNotFoundException)->setModel(ReceiptBook::class, [$book->id]);
        }

        return $this->details($book, $filters);
    }

    /**
     * Why this receipt number can't go on a journal entry of the service, or
     * null if it can: it must be a serial printed in a book given to that service.
     */
    public function receiptNumberProblem(string $receiptNumber, ?int $tenantId): ?string
    {
        $receiptNumber = trim($receiptNumber);

        if (! ctype_digit($receiptNumber)) {
            return "Receipt number {$receiptNumber} is not a serial number — enter a number from one of this service's receipt books.";
        }

        $book = $this->books->findBySerial((int) $receiptNumber);

        if ($book === null) {
            return "Receipt number {$receiptNumber} has not been given to any service — it is not in any receipt book.";
        }

        if ($book->tenant_id !== $tenantId) {
            return "Receipt number {$receiptNumber} belongs to a receipt book given to another service, not this one.";
        }

        return null;
    }

    public function delete(ReceiptBook $book): void
    {
        $this->books->delete($book);
    }

    /**
     * A book number is printed once, and a serial belongs to one book only —
     * across every service, since the books are issued centrally.
     */
    private function assertAvailable(ReceiptBookData $data, ?int $exceptId = null): void
    {
        if ($data->serialTo < $data->serialFrom) {
            throw new RuntimeException('The last serial must be the same as or higher than the first serial.');
        }

        if ($this->books->bookNumberTaken($data->bookNumber, $exceptId)) {
            throw new RuntimeException("Book number {$data->bookNumber} is already in use.");
        }

        $overlap = $this->books->findOverlappingForUpdate($data->serialFrom, $data->serialTo, $exceptId);

        if ($overlap) {
            throw new RuntimeException("Serials {$data->serialFrom}–{$data->serialTo} overlap book {$overlap->book_number} ({$overlap->serial_from}–{$overlap->serial_to}).");
        }
    }
}
