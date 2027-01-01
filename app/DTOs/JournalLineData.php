<?php

namespace App\DTOs;

final readonly class JournalLineData
{
    public function __construct(
        public int $accountId,
        public float $debit,
        public float $credit,
        public ?int $costCenterId = null,
        public ?string $description = null,
        public ?string $currency = null,
        public ?float $exchangeRate = null,
        public ?float $foreignAmount = null,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            accountId: (int) $data['account_id'],
            debit: (float) ($data['debit'] ?? 0),
            credit: (float) ($data['credit'] ?? 0),
            costCenterId: isset($data['cost_center_id']) ? (int) $data['cost_center_id'] : null,
            description: $data['description'] ?? null,
            currency: $data['currency'] ?? null,
            exchangeRate: isset($data['exchange_rate']) ? (float) $data['exchange_rate'] : null,
            foreignAmount: isset($data['foreign_amount']) ? (float) $data['foreign_amount'] : null,
        );
    }

    /**
     * A line typed in a foreign currency: debit and credit are converted to
     * the base currency, and the typed amount and rate are kept beside them.
     *
     * @param  float  $rate  base-currency units for one unit of $currency
     */
    public static function foreign(int $accountId, float $debit, float $credit, string $currency, float $rate, ?int $costCenterId = null, ?string $description = null): self
    {
        return new self(
            accountId: $accountId,
            debit: round($debit * $rate, 2),
            credit: round($credit * $rate, 2),
            costCenterId: $costCenterId,
            description: $description,
            currency: $currency,
            exchangeRate: $rate,
            foreignAmount: round($debit + $credit, 2),
        );
    }
}
