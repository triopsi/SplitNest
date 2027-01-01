<?php

/** Start an isolated browser-test application with fictional household data and a disposable SQLite database. */

use App\Models\Budget;
use App\Models\Expense;
use App\Models\Income;
use App\Models\Participant;
use App\Models\User;
use App\Support\MonthlyDashboardLayout;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Input\ArgvInput;

require __DIR__.'/../vendor/autoload.php';

$database = tempnam(sys_get_temp_dir(), 'fairsnug-browser-');
if ($database === false) {
    throw new RuntimeException('Cannot create a disposable browser database.');
}
foreach (['app/private', 'app/public', 'framework/views', 'framework/cache/data', 'framework/sessions', 'logs'] as $directory) {
    mkdir($database.'.storage/'.$directory, 0700, true);
}
foreach ([
    'APP_ENV' => 'browser',
    'APP_NAME' => 'FairSnug',
    'LARAVEL_STORAGE_PATH' => $database.'.storage',
    'FILESYSTEM_DISK' => 'local',
    'APP_URL' => 'http://127.0.0.1:8081',
    'ASSET_URL' => 'http://127.0.0.1:8081',
    'APP_LOCALE' => 'de',
    'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
    'DB_CONNECTION' => 'sqlite',
    'DB_URL' => '',
    'DB_DATABASE' => $database,
    'SESSION_DRIVER' => 'database',
    'SESSION_COOKIE' => 'fairsnug_browser_session',
    'SESSION_SECURE_COOKIE' => 'false',
    'CACHE_STORE' => 'array',
    'QUEUE_CONNECTION' => 'sync',
    'MAIL_MAILER' => 'array',
    'APP_CONFIG_CACHE' => $database.'.config.php',
] as $name => $value) {
    putenv($name.'='.$value);
    $_ENV[$name] = $_SERVER[$name] = $value;
}
register_shutdown_function(static function () use ($database): void {
    foreach (glob($database.'*') as $file) {
        if (is_dir($file)) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($file, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
                $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
            }
            rmdir($file);

            continue;
        }
        @unlink($file);
    }
});

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]);

$layout = MonthlyDashboardLayout::defaults();
$layout[0]['x'] = 8;
$layout[2]['x'] = 0;
foreach (['default', 'custom'] as $variant) {
    User::factory()->create(['name' => 'Browser Admin', 'email' => $variant.'@example.test', 'password' => 'Browser-test-password-2027', 'is_admin' => true, 'locale' => 'de', 'monthly_dashboard_layout' => $variant === 'custom' ? $layout : null]);
}
$first = Participant::create(['name' => 'Alexandra-Langnamige Beispielperson', 'account_balance' => '-500', 'account_balance_month' => '2027-01']);
$second = Participant::create(['name' => 'Sam Beispielperson']);
$budget = Budget::factory()->create(['name' => 'Gemeinsame Rücklagen und langfristige Haushaltsanschaffungen']);
foreach ([$first, $second] as $participant) {
    Income::create(['participant_id' => $participant->id, 'name' => 'Salary', 'amount_cents' => 12345678, 'start_month' => '2027-01', 'interval_months' => 1]);
}
Income::create(['participant_id' => $first->id, 'name' => 'Earmarked savings', 'amount_cents' => 50000, 'start_month' => '2027-01', 'interval_months' => 1, 'budget_id' => $budget->id]);
foreach (range(1, 8) as $index) {
    Expense::create(['name' => 'Recurring shared household expense '.$index, 'payer_id' => $index % 2 ? $first->id : null, 'amount_cents' => 1234567, 'start_month' => '2027-01', 'interval_months' => 1, 'split_mode' => 'equal', 'shares' => [['participant_id' => $first->id], ['participant_id' => $second->id]]]);
}

exit($app->handleCommand(new ArgvInput(['artisan', 'serve', '--host=127.0.0.1', '--port=8081', '--no-reload', '--no-interaction'])));
