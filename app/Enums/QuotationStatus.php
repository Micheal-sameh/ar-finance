<?php

namespace App\Enums;

enum QuotationStatus: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Converted = 'converted';

    public function isEditable(): bool
    {
        return $this === self::Draft;
    }

    /** The client has seen it and has not said no. */
    public function isConvertible(): bool
    {
        return $this === self::Sent || $this === self::Accepted;
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Sent => 'Sent',
            self::Accepted => 'Accepted',
            self::Declined => 'Declined',
            self::Converted => 'Converted',
        };
    }
}
