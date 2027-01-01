<?php

namespace App\Console\Commands;

use App\Services\CloseDueMonths;
use App\Services\SendClosingReminders;
use Illuminate\Console\Command;

/** Process closing deadlines before sending reminders for plans that remain open. */
class ProcessMonthlyClosingsCommand extends Command
{
    protected $signature = 'fairsnug:process-closings';

    /** @var list<string> Preserve existing scripts using the former project name. */
    protected $aliases = ['splitnest:process-closings'];

    protected $description = 'Process due automatic monthly closings, then reminders for remaining open plans';

    /** Respect both opt-in schedules and report closing or reminder failures to the scheduler. */
    public function handle(CloseDueMonths $closings, SendClosingReminders $reminders): int
    {
        $closed = $closings->run();
        $sent = $reminders->run();
        $this->info("Automatic closings: {$closed['closed']} closed, {$closed['skipped']} skipped, {$closed['failed']} failed.");
        $this->info("Closing reminders: {$sent['sent']} sent, {$sent['skipped']} skipped, {$sent['failed']} failed.");

        return $closed['failed'] + $sent['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
