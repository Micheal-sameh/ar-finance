<?php

namespace App\DTOs;

final readonly class ReceiptBookData
{
    public function __construct(
        public int $bookNumber,
        public int $serialFrom,
        public int $serialTo,
    ) {}
}
