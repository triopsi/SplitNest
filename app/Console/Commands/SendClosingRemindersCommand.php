<?php

namespace App\Console\Commands;

use App\Services\SendClosingReminders;
use Illuminate\Console\Command;

/** Run due administrator reminders through the scheduler or the console. */
class SendClosingRemindersCommand extends Command
{
    protected $signature = 'fairsnug:remind-closings';

    /** @var list<string> Preserve existing scripts using the former project name. */
    protected $aliases = ['splitnest:remind-closings'];

    protected $description = 'Send due reminders for open monthly plans to administrators';

    /** Send due reminders and report delivery failures through the command exit status. */
    public function handle(SendClosingReminders $reminders): int
    {
        $result = $reminders->run();
        $this->info("Closing reminders: {$result['sent']} sent, {$result['skipped']} skipped, {$result['failed']} failed.");

        return $result['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
