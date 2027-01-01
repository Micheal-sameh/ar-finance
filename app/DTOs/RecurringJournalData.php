<?php

namespace App\DTOs;

use App\Enums\RecurrenceFrequency;

final readonly class RecurringJournalData
{
    /**
     * @param  array<int, array{account_id: int, debit: float, credit: float, cost_center_id: ?int, exchange_rate: ?float, description: ?string}>  $lines  amounts in the account's currency
     */
    public function __construct(
        public string $description,
        public ?string $reference,
        public RecurrenceFrequency $frequency,
        public string $nextDueDate,
        public ?string $endDate,
        public array $lines,
    ) {}
}
