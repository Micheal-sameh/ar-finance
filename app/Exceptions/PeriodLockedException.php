<?php

namespace App\Exceptions;

use RuntimeException;

class PeriodLockedException extends RuntimeException
{
    public static function forDate(string $serviceName, string $lockDate, string $date): self
    {
        return new self("{$serviceName}'s books are closed up to {$lockDate}, so nothing dated {$date} can be posted. Use a later date, or ask for the period to be reopened.");
    }
}
