<?php

namespace App\Repositories\Contracts;

use App\Models\Client;
use App\Models\CreditNote;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface CreditNoteRepositoryInterface
{
    /**
     * @param  array{from?: string, to?: string, search?: string}  $filters
     */
    public function paginate(array $filters = [], int $perPage = 25): LengthAwarePaginator;

    public function find(int $id): ?CreditNote;

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function create(array $attributes, array $lines): CreditNote;

    /** Credit notes dated in a range, for the VAT return. */
    public function issuedBetween(string $from, string $to): Collection;

    public function forClient(Client $client): Collection;

    public function count(): int;
}
