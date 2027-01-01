<?php

namespace App\Exceptions;

use RuntimeException;

class BankTransactionMatchException extends RuntimeException
{
    public static function amountMismatch(): self
    {
        return new self('That journal line does not match this transaction\'s amount.');
    }

    public static function wrongAccount(): self
    {
        return new self('That journal line is not posted to this bank account\'s ledger account.');
    }

    public static function reconciled(): self
    {
        return new self('This transaction is part of a finished reconciliation and can no longer be changed.');
    }

    public static function closedPeriod(string $date): self
    {
        return new self("This transaction is dated on or before the last reconciled statement ({$date}) and can no longer be matched.");
    }

    public static function lineAlreadyMatched(): self
    {
        return new self('That journal line is already matched to another transaction.');
    }

    public static function alreadyMatched(): self
    {
        return new self('This transaction is already matched — unmatch it first.');
    }
}
