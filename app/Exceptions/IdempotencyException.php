<?php

namespace App\Exceptions;

use RuntimeException;

/** A repeat that cannot be answered; the code is the HTTP status. */
class IdempotencyException extends RuntimeException
{
    public static function malformedKey(): self
    {
        return new self('The request could not be identified. Reload the page and try again.', 400);
    }

    public static function inProgress(): self
    {
        return new self('This is already being processed. Give it a moment, then check before trying again.', 409);
    }

    public static function keyReused(): self
    {
        return new self('This request was already used for something else. Reload the page and try again.', 422);
    }
}
