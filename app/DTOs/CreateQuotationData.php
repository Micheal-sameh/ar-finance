<?php

namespace App\DTOs;

final readonly class CreateQuotationData
{
    /**
     * @param  InvoiceLineData[]  $lines
     */
    public function __construct(
        public int $clientId,
        public string $quotationNumber,
        public string $issueDate,
        public ?string $validUntil,
        public string $currency,
        public ?string $notes,
        public array $lines,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            clientId: (int) $data['client_id'],
            quotationNumber: $data['quotation_number'],
            issueDate: $data['issue_date'],
            validUntil: $data['valid_until'] ?? null,
            currency: strtoupper($data['currency']),
            notes: $data['notes'] ?? null,
            lines: array_map(fn (array $line) => InvoiceLineData::fromArray($line), array_values($data['lines'])),
        );
    }
}
