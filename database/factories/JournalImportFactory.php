<?php

namespace Database\Factories;

use App\Enums\JournalImportStatus;
use App\Models\JournalImport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JournalImport>
 */
class JournalImportFactory extends Factory
{
    public function definition(): array
    {
        return [
            'status' => JournalImportStatus::Previewed,
            'rows' => [],
            'preview' => [],
            'entries_total' => 0,
            'entries_processed' => 0,
            'errors' => null,
        ];
    }
}
