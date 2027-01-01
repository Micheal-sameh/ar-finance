<?php

namespace App\Exceptions;

use RuntimeException;

class JournalReversalException extends RuntimeException
{
    public static function notManual(): self
    {
        return new self('Only manual journal entries can be reversed or copied here. An entry posted by an invoice, expense, payroll run or another record has to be corrected from that record.');
    }

    public static function alreadyReversed(int $reversalId): self
    {
        return new self("This entry was already reversed by entry #{$reversalId}.");
    }

    public static function bankMatched(): self
    {
        return new self('This entry has a line matched to a bank transaction, so it cannot be reversed. Unmatch it in bank reconciliation first, if that reconciliation is not finished.');
    }
}
