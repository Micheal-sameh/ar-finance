<?php

namespace App\Enums;

enum JournalImportStatus: string
{
    case Previewed = 'previewed';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Previewed => 'Ready to save',
            self::Processing => 'Posting',
            self::Completed => 'Completed',
            self::Failed => 'Failed',
        };
    }

    public function canBeSaved(): bool
    {
        return $this === self::Previewed;
    }
}
