<?php

namespace App\DTOs;

final readonly class CreateCreditNoteData
{
    /**
     * @param  array<int, float>  $amounts  pre-tax amount to credit, keyed by invoice line id
     */
    public function __construct(
        public string $creditNoteNumber,
        public string $issueDate,
        public ?string $reason,
        public array $amounts,
        public ?int $fxGainLossAccountId,
    ) {}
}
