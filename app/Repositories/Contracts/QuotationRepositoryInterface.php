<?php

namespace App\Repositories\Contracts;

use App\Models\Client;
use App\Models\Quotation;
use Illuminate\Pagination\LengthAwarePaginator;

interface QuotationRepositoryInterface
{
    /**
     * @param  array{status?: string, from?: string, to?: string, search?: string}  $filters
     */
    public function paginate(array $filters = [], int $perPage = 25): LengthAwarePaginator;

    /**
     * @return array<string, int>
     */
    public function statusCounts(): array;

    public function find(int $id): ?Quotation;

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function create(array $attributes, array $lines): Quotation;

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int, array<string, mixed>>|null  $lines  replaces every line when given
     */
    public function update(Quotation $quotation, array $attributes, ?array $lines = null): Quotation;

    public function existsForClient(Client $client): bool;
}
