<?php

namespace App\Repositories\Eloquent;

use App\Models\Client;
use App\Models\CreditNote;
use App\Repositories\Contracts\CreditNoteRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class EloquentCreditNoteRepository implements CreditNoteRepositoryInterface
{
    public function paginate(array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        return CreditNote::query()
            ->with(['client', 'invoice:id,invoice_number', 'tenant:id,name'])
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('issue_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->whereDate('issue_date', '<=', $to))
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('credit_note_number', 'like', "%{$search}%")
                        ->orWhereHas('invoice', fn ($q) => $q->where('invoice_number', 'like', "%{$search}%"))
                        ->orWhereHas('client', fn ($q) => $q->where('name', 'like', "%{$search}%"));
                });
            })
            ->orderByDesc('issue_date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function find(int $id): ?CreditNote
    {
        return CreditNote::query()->with(['client', 'invoice', 'lines.account', 'tenant'])->find($id);
    }

    public function create(array $attributes, array $lines): CreditNote
    {
        $creditNote = CreditNote::create($attributes);
        $creditNote->lines()->createMany($lines);

        return $creditNote;
    }

    public function issuedBetween(string $from, string $to): Collection
    {
        return CreditNote::query()
            ->whereDate('issue_date', '>=', $from)
            ->whereDate('issue_date', '<=', $to)
            ->get();
    }

    public function forClient(Client $client): Collection
    {
        return CreditNote::query()
            ->with('invoice:id,invoice_number')
            ->where('client_id', $client->id)
            ->orderByDesc('issue_date')
            ->orderByDesc('id')
            ->get();
    }

    public function count(): int
    {
        return CreditNote::query()->count();
    }
}
