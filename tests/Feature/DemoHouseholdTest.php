<?php

namespace Tests\Feature;

use App\Events\MonthClosed;
use App\Filament\Pages\Settlement;
use App\Filament\Pages\SystemSettings;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\HouseholdInvitation;
use App\Models\Income;
use App\Models\MonthlyClosing;
use App\Models\Participant;
use App\Models\User;
use App\Services\LoadDemoHousehold;
use App\Services\SettlementCalculator;
use App\Support\MonthlyDashboardLayout;
use App\Support\Settings;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Confirmed demo setup replaces household records atomically while preserving administrator access. */
class DemoHouseholdTest extends TestCase
{
    use RefreshDatabase;

    /** Use a stable reference month and the real Filament panel for all action tests. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2027, 1, 15)->startOfDay());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    /**
     * Mount and cancel the destructive modal without submitting it.
     * Expects existing household records and settings to remain unchanged.
     */
    public function test_opening_and_cancelling_confirmation_does_not_replace_data(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $person = Participant::create(['name' => 'Real household']);
        Settings::set('automatic_closing_enabled', '1');

        Livewire::test(SystemSettings::class)->mountAction('loadDemoData')->unmountAction();

        $this->assertModelExists($person);
        $this->assertDatabaseCount('participants', 1);
        $this->assertSame('1', Settings::get('automatic_closing_enabled'));
    }

    /**
     * Submit invalid confirmation text or an unsupported reference month.
     * Expects validation errors before any existing household data is deleted.
     */
    #[DataProvider('invalidConfirmations')]
    public function test_invalid_confirmation_keeps_existing_household(string $month, string $confirmation, string $field): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $person = Participant::create(['name' => 'Keep me']);

        Livewire::test(SystemSettings::class)->callAction('loadDemoData', ['month' => $month, 'confirmation' => $confirmation])
            ->assertHasActionErrors([$field]);

        $this->assertModelExists($person);
        $this->assertDatabaseCount('participants', 1);
    }

    /**
     * Supply destructive-action inputs that must never authorize replacement.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function invalidConfirmations(): array
    {
        return [
            'missing confirmation' => ['2027-01', '', 'confirmation'],
            'wrong confirmation' => ['2027-01', 'demo', 'confirmation'],
            'invalid month' => ['2027-13', 'DEMO', 'month'],
            'unsupported lower boundary' => ['2000-12', 'DEMO', 'month'],
        ];
    }

    /**
     * Confirm the real settings action after creating household data and an account.
     * Expects complete demo data, a useful redirect, preserved credentials and disabled financial automation.
     */
    public function test_confirmed_action_loads_examples_without_changing_accounts_or_sending_mail(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'monthly_dashboard_layout' => MonthlyDashboardLayout::defaults()]);
        $member = User::factory()->create(['is_admin' => false]);
        $this->actingAs($admin);
        $password = $admin->password;
        $person = Participant::create(['name' => 'Real household']);
        $budget = Budget::create(['name' => 'Existing pool']);
        $expense = Expense::create([
            'name' => 'Existing bill', 'payer_id' => $person->id, 'budget_id' => $budget->id,
            'amount_cents' => 1000, 'start_month' => '2025-01', 'interval_months' => 1,
            'split_mode' => 'equal', 'shares' => [['participant_id' => $person->id]],
        ]);
        $income = Income::create([
            'name' => 'Existing refund', 'participant_id' => $person->id, 'expense_id' => $expense->id,
            'amount_cents' => 100, 'start_month' => '2025-01', 'interval_months' => 1,
        ]);
        $invitation = HouseholdInvitation::factory()->create(['invited_by' => $admin->id]);
        MonthlyClosing::create(['month' => '2025-01', 'snapshot' => [], 'closed_at' => now(), 'closed_by' => $admin->id]);
        Settings::set('closing_reminder_enabled', '1');
        Settings::set('automatic_closing_enabled', '1');
        Settings::set('automatic_closing_completed:2027-01', '1');
        Settings::set('mail_body', 'Keep my custom template');
        Mail::fake();
        Event::fake([MonthClosed::class]);

        Livewire::test(SystemSettings::class)->callAction('loadDemoData', ['month' => '2027-01', 'confirmation' => 'DEMO'])
            ->assertHasNoActionErrors()->assertRedirect(Settlement::getUrl(['month' => '2027-01']));

        $this->assertModelMissing($person);
        $this->assertModelMissing($budget);
        $this->assertModelMissing($expense);
        $this->assertModelMissing($income);
        $this->assertModelMissing($invitation);
        $this->assertDatabaseCount('users', 2);
        $this->assertModelExists($member);
        $this->assertSame($password, $admin->fresh()->password);
        $this->assertNull($admin->fresh()->monthly_dashboard_layout);
        $this->assertAuthenticatedAs($admin);
        $this->assertDatabaseCount('participants', 3);
        $this->assertDatabaseCount('incomes', 8);
        $this->assertDatabaseCount('expenses', 16);
        $this->assertDatabaseCount('budgets', 3);
        $this->assertDatabaseCount('monthly_closings', 2);
        $this->assertNull(MonthlyClosing::where('month', '2027-01')->first());
        $this->assertSame(0, Participant::whereNotNull('email')->count());
        $this->assertFalse(Settings::closingReminder()['enabled']);
        $this->assertFalse(Settings::automaticClosing()['enabled']);
        $this->assertNull(Settings::get('automatic_closing_completed:2027-01'));
        $this->assertSame('Keep my custom template', Settings::mailBody());
        Mail::assertNothingSent();
        Event::assertNotDispatched(MonthClosed::class);
    }

    /**
     * Rebuild the demo twice and calculate current and future months.
     * Expects replacement without duplicates and valid reports for every supported split and funding scenario.
     */
    public function test_repeated_imports_produce_complete_calculable_examples(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        app(LoadDemoHousehold::class)->replace($admin, '2027-01');
        app(LoadDemoHousehold::class)->replace($admin, '2027-01');

        $reports = app(SettlementCalculator::class)->calculateMany(['2027-01', '2027-02', '2027-03', '2027-07']);

        $this->assertDatabaseCount('participants', 3);
        $this->assertDatabaseCount('expenses', 16);
        $this->assertDatabaseCount('monthly_closings', 2);
        $this->assertEqualsCanonicalizing(['income', 'equal', 'percentage', 'personal'], Expense::distinct()->pluck('split_mode')->all());
        foreach ($reports as $report) {
            $this->assertIsArray($report);
            $this->assertCount(3, $report['participants']);
            $this->assertGreaterThan(0, $report['total_income_cents']);
            $this->assertGreaterThan(0, $report['total_expense_cents']);
            $this->assertNotEmpty($report['payment_instructions']);
        }
        $this->assertNotSame($reports['2027-01']['total_expense_cents'], $reports['2027-02']['total_expense_cents']);
        $this->get('/admin/login')->assertOk();
    }

    /**
     * Fail during the first income insertion after household deletion has started.
     * Expects the database transaction to restore old records and automation settings completely.
     */
    public function test_generation_failure_rolls_back_deletions_and_settings(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $person = Participant::create(['name' => 'Keep me after failure']);
        $budget = Budget::create(['name' => 'Existing savings']);
        Settings::set('closing_reminder_enabled', '1');
        Event::listen('eloquent.creating: '.Income::class, function (): void {
            throw new RuntimeException('Simulated generation failure');
        });

        try {
            app(LoadDemoHousehold::class)->replace($admin, '2027-01');
            $this->fail('The simulated failure must be propagated.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated generation failure', $exception->getMessage());
        }

        $this->assertModelExists($person);
        $this->assertModelExists($budget);
        $this->assertDatabaseCount('participants', 1);
        $this->assertDatabaseCount('incomes', 0);
        $this->assertSame('1', Settings::get('closing_reminder_enabled'));
    }

    /**
     * Invoke household replacement with a non-administrator account.
     * Expects a forbidden response and no household changes even outside the UI.
     */
    public function test_non_administrator_cannot_replace_household(): void
    {
        $member = User::factory()->create(['is_admin' => false]);
        $person = Participant::create(['name' => 'Protected household']);
        $this->actingAs($member)->get('/admin/system-settings')->assertForbidden();

        try {
            app(LoadDemoHousehold::class)->replace($member, '2027-01');
            $this->fail('Members must not replace the household.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $this->assertModelExists($person);
        $this->assertDatabaseCount('participants', 1);
    }

    /**
     * Bypass the form with an invalid month passed directly to the shared importer.
     * Expects validation to reject the request before any existing records are removed.
     */
    public function test_invalid_service_month_never_deletes_records(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $person = Participant::create(['name' => 'Preserved on invalid month']);

        try {
            app(LoadDemoHousehold::class)->replace($admin, '2027-13');
            $this->fail('Invalid months must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('month', $exception->errors());
        }

        $this->assertModelExists($person);
        $this->assertDatabaseCount('participants', 1);
    }

    /**
     * Run the CLI without confirmation in an unattended session.
     * Expects cancellation and preservation of existing household records.
     */
    public function test_unattended_command_does_not_replace_data_without_force(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $person = Participant::create(['name' => 'Preserved']);

        $this->artisan('fairsnug:demo', ['user' => $admin->id, '--no-interaction' => true])
            ->expectsOutput(__('demo.cancelled'))->assertSuccessful();

        $this->assertModelExists($person);
    }

    /**
     * Select a regular account as the CLI operator, even with force enabled.
     * Expects an error and no demo generation.
     */
    public function test_forced_command_still_requires_an_administrator(): void
    {
        $member = User::factory()->create(['is_admin' => false]);

        $this->artisan('fairsnug:demo', ['user' => $member->id, '--force' => true])
            ->expectsOutput(__('demo.admin_required'))->assertFailed();

        $this->assertDatabaseCount('participants', 0);
    }

    /**
     * Explicitly authorize a noninteractive demo installation from the console.
     * Expects the same fictional household as the settings action and no duplicate accounts.
     */
    public function test_forced_command_uses_the_shared_demo_importer(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->artisan('fairsnug:demo', ['user' => $admin->id, '--month' => '2027-01', '--force' => true])
            ->expectsOutput(__('demo.loaded'))->assertSuccessful();

        $this->assertDatabaseCount('participants', 3);
        $this->assertDatabaseCount('users', 1);
    }
}
