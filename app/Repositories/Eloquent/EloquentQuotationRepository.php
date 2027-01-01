<?php

namespace App\Repositories\Eloquent;

use App\Models\Client;
use App\Models\Quotation;
use App\Repositories\Contracts\QuotationRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

class EloquentQuotationRepository implements QuotationRepositoryInterface
{
    public function paginate(array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        return Quotation::query()
            ->with(['client', 'lines', 'tenant:id,name'])
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('issue_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->whereDate('issue_date', '<=', $to))
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('quotation_number', 'like', "%{$search}%")
                        ->orWhereHas('client', fn ($q) => $q->where('name', 'like', "%{$search}%"));
                });
            })
            ->orderByDesc('issue_date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function statusCounts(): array
    {
        return Quotation::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->toBase()
            ->pluck('total', 'status')
            ->all();
    }

    public function find(int $id): ?Quotation
    {
        return Quotation::query()->with(['client', 'lines.account', 'convertedInvoice:id,invoice_number', 'tenant'])->find($id);
    }

    public function create(array $attributes, array $lines): Quotation
    {
        $quotation = Quotation::create($attributes);
        $quotation->lines()->createMany($lines);

        return $quotation;
    }

    public function update(Quotation $quotation, array $attributes, ?array $lines = null): Quotation
    {
        $quotation->update($attributes);

        if ($lines !== null) {
            $quotation->lines()->delete();
            $quotation->lines()->createMany($lines);
        }

        return $quotation;
    }

    public function existsForClient(Client $client): bool
    {
        return Quotation::query()->where('client_id', $client->id)->exists();
    }
}
