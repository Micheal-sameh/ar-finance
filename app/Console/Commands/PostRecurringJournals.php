<?php

namespace App\Console\Commands;

use App\Services\RecurringJournalService;
use Illuminate\Console\Command;

class PostRecurringJournals extends Command
{
    protected $signature = 'journals:post-recurring';

    protected $description = 'Post every recurring journal entry that is due, catching up missed dates';

    public function handle(RecurringJournalService $recurring): int
    {
        $result = $recurring->postDue(today()->toDateString());

        foreach ($result['failures'] as $id => $message) {
            $this->warn("Template {$id}: {$message}");
        }

        $this->info("Posted {$result['posted']} recurring entries.");

        return self::SUCCESS;
    }
}
