<?php

namespace Tests\Feature;

use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Expenses\Pages\ManageExpenses;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\Participant;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** Expense CSV downloads preserve exact amounts and table scope without exposing spreadsheet formulas. */
class ExpenseCsvExportTest extends TestCase
{
    use RefreshDatabase;

    /** Use the installed admin panel for action and filter integration tests. */
    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    /** Create a valid recurring configured expense without requiring a monthly income report.
     * @param  array<string, mixed>  $attributes
     */
    private function expense(Participant $payer, array $attributes = []): Expense
    {
        return Expense::create([
            'name' => 'Internet', 'payer_id' => $payer->id, 'amount_cents' => 1275,
            'split_mode' => 'personal', 'shares' => [['participant_id' => $payer->id]],
            'start_month' => '2027-01', 'interval_months' => 1, ...$attributes,
        ]);
    }

    /** Decode and parse the real action download, including quoted separators and embedded newlines.
     * @return list<list<string|null>>
     */
    private function rows(Testable $page): array
    {
        $csv = base64_decode($page->effects['download']['content'], true);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, substr($csv, 3));
        rewind($stream);
        $rows = [];
        while (($row = fgetcsv($stream, null, ';', '"', '')) !== false) {
            $rows[] = $row;
        }
        fclose($stream);

        return $rows;
    }

    /** Download a quarterly cost with future prices, Unicode, quoted notes and a joint-account expense.
     * Expects a complete CSV with distinct base/next prices, exact cents and readable configuration.
     */
    public function test_export_includes_schedules_splits_prices_and_joint_accounts(): void
    {
        $this->travelTo(Carbon::parse('2027-03-15 12:00:00'));
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $first = Participant::create(['name' => 'Jörg']);
        $second = Participant::create(['name' => 'Sam']);
        $budget = Budget::factory()->create(['name' => 'Travel']);
        $expense = $this->expense($first, [
            'name' => 'Water; "München"', 'interval_months' => 3, 'end_month' => '2027-12',
            'split_mode' => 'percentage', 'budget_id' => $budget->id,
            'shares' => [['participant_id' => $first->id, 'percentage' => '55'], ['participant_id' => $second->id, 'percentage' => '45']],
            'price_changes' => [['month' => '2027-02', 'amount' => '20.01']], 'notes' => "First; line\nSecond \"line\"",
        ]);
        $this->expense($first, ['payer_id' => null, 'name' => 'Joint fee', 'amount_cents' => 499, 'interval_months' => 0]);

        $page = Livewire::test(ManageExpenses::class)->callAction('exportCsv')->assertHasNoActionErrors()
            ->assertFileDownloaded('splitnest-expenses-2027-03-15.csv', null, 'text/csv; charset=UTF-8');
        $rows = $this->rows($page);

        $this->assertCount(3, $rows);
        $this->assertCount(16, $rows[0]);
        $this->assertSame([
            (string) $expense->id, 'Water; "München"', 'Jörg', '12.75', 'EUR', '3', '2027-01', '2027-12', '2027-04', '20.01',
            'Fixed percentages', 'Jörg (55%) | Sam (45%)', 'Travel', '', '2027-02: 20.01 EUR', "First; line\nSecond \"line\"",
        ], $rows[1]);
        $this->assertSame('Joint account', $rows[2][2]);
        $this->assertSame('4.99', $rows[2][3]);
        $this->assertSame('', $rows[2][8]);
        $this->assertSame('', $rows[2][9]);
        $this->assertDatabaseCount('expenses', 2);
    }

    /** Apply joint-account and split filters plus a name search on a paginated, sorted table.
     * Expects all matching rows across pages in the chosen order, excluding every nonmatching expense.
     */
    public function test_export_respects_search_filters_and_sorting_but_not_pagination(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $person = Participant::create(['name' => 'Alex']);
        for ($number = 1; $number <= 12; $number++) {
            $this->expense($person, ['name' => sprintf('Utility %02d', $number), 'payer_id' => null, 'split_mode' => 'equal']);
        }
        $this->expense($person, ['name' => 'Utility private', 'split_mode' => 'equal']);
        $this->expense($person, ['name' => 'Other joint', 'payer_id' => null, 'split_mode' => 'equal']);
        $this->expense($person, ['name' => 'Utility personal', 'payer_id' => null]);

        $page = Livewire::test(ManageExpenses::class)
            ->filterTable('joint_account', 'joint')->filterTable('split_mode', 'equal')->searchTable('Utility')
            ->sortTable('name', 'desc')->set('tableRecordsPerPage', 10)->call('gotoPage', 2)
            ->callAction('exportCsv')->assertHasNoActionErrors()->assertFileDownloaded();
        $rows = $this->rows($page);

        $this->assertCount(13, $rows);
        $this->assertSame(array_map(fn (int $number): string => sprintf('Utility %02d', $number), range(12, 1)), array_column(array_slice($rows, 1), 1));
    }

    /** Export an empty table with its normal download action.
     * Expects column headers and a valid downloadable CSV instead of an error or missing action.
     */
    public function test_empty_export_contains_column_headers(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        $page = Livewire::test(ManageExpenses::class)->callAction('exportCsv')->assertFileDownloaded();
        $rows = $this->rows($page);

        $this->assertCount(1, $rows);
        $this->assertSame('Name', $rows[0][1]);
        $this->assertSame('Base amount', $rows[0][3]);
    }

    /** Export with the German interface and a savings destination.
     * Expects translated headers, comma decimals and the pool name without adding currency symbols to amounts.
     */
    public function test_german_export_formats_money_and_savings_names(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true, 'locale' => 'de']));
        app()->setLocale('de');
        $person = Participant::create(['name' => 'Alex']);
        $pool = Budget::factory()->create(['name' => 'Urlaub']);
        $this->expense($person, ['savings_budget_id' => $pool->id]);

        $page = Livewire::test(ManageExpenses::class)->callAction('exportCsv')->assertFileDownloaded();
        $rows = $this->rows($page);

        $this->assertSame('Bezeichnung', $rows[0][1]);
        $this->assertSame('Grundbetrag', $rows[0][3]);
        $this->assertSame('12,75', $rows[1][3]);
        $this->assertSame('Urlaub', $rows[1][13]);
    }

    /** Export formula-like user text, including leading control characters and Unicode whitespace.
     * Expects literal spreadsheet cells while keeping normal quoted and numeric values intact.
     */
    public function test_user_controlled_cells_cannot_be_interpreted_as_formulas(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $person = Participant::create(['name' => '@Alex']);
        $cases = ['=1+1', '+1+1', '-1+1', '@SUM(1,1)', '  =1+1', "\t=1+1", "\r=1+1", "\n=1+1", "\u{FEFF}=1+1"];
        foreach ($cases as $value) {
            $this->expense($person, ['name' => $value, 'notes' => $value]);
        }

        $page = Livewire::test(ManageExpenses::class)->callAction('exportCsv')->assertFileDownloaded();
        $rows = array_slice($this->rows($page), 1);

        $this->assertCount(9, $rows);
        foreach ($cases as $index => $value) {
            $this->assertSame("'".$value, $rows[$index][1]);
            $this->assertSame("'".$value, $rows[$index][15]);
            $this->assertSame("'@Alex", $rows[$index][2]);
            $this->assertSame('12.75', $rows[$index][3]);
        }
    }

    /** Revoke admin access after the expense page has been mounted.
     * Expects the export action to reject the request and produce no download.
     */
    public function test_revoked_admin_cannot_export_expenses(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        $page = Livewire::test(ManageExpenses::class);
        $admin->update(['is_admin' => false]);

        $page->call('mountAction', 'exportCsv')->assertForbidden()->assertNoFileDownloaded();
    }

    /** Open the expense export's parent page without authentication.
     * Expects the normal login redirect rather than access to household cost data.
     */
    public function test_guests_cannot_access_the_expense_export_page(): void
    {
        $this->get(ExpenseResource::getUrl())->assertRedirect('/admin/login');
    }
}
