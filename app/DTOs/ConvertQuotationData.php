<?php

namespace App\DTOs;

/**
 * What an invoice needs that a quotation does not carry.
 */
final readonly class ConvertQuotationData
{
    public function __construct(
        public string $invoiceNumber,
        public string $issueDate,
        public string $dueDate,
        public float $exchangeRate,
        public int $receivableAccountId,
        public ?int $taxPayableAccountId,
    ) {}
}
