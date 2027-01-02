<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\LoadDemoHousehold;
use Illuminate\Console\Command;

/** Provide explicitly confirmed, repeatable demo data using the same importer as the settings page. */
class LoadDemoHouseholdCommand extends Command
{
    protected $signature = 'fairsnug:demo {user : Existing administrator ID} {--month= : Reference month (YYYY-MM)} {--force : Explicitly replace household data without an interactive prompt}';

    protected $description = 'Replace household planning with fictional screenshot data; preserve login accounts';

    /** Validate the operator and require confirmation before replacing any household records. */
    public function handle(LoadDemoHousehold $demo): int
    {
        $user = User::query()->where('is_admin', true)->find($this->argument('user'));
        if (! $user) {
            $this->error(__('demo.admin_required'));

            return self::FAILURE;
        }
        if (! $this->option('force') && (! $this->input->isInteractive() || ! $this->confirm(__('demo.confirm_description'), false))) {
            $this->info(__('demo.cancelled'));

            return self::SUCCESS;
        }
        $demo->replace($user, $this->option('month') ?? now()->format('Y-m'));
        $this->info(__('demo.loaded'));

        return self::SUCCESS;
    }
}
