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
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\StreamedResponse;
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

    /** Parse the native HTTP download, including quoted separators and embedded newlines.
     * @return list<list<string|null>>
     */
    private function rows(TestResponse $response): array
    {
        $csv = $response->streamedContent();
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

    /** Follow the rendered action URL instead of asking Livewire to execute a buffered download. */
    private function download(?Testable $page = null): TestResponse
    {
        $page ??= Livewire::test(ManageExpenses::class);
        $url = $page->instance()->getAction('exportCsv')->getUrl();
        $this->assertStringStartsWith(route('expenses.export.csv'), $url);
        $response = $this->get($url)->assertOk()->assertDownload()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertInstanceOf(StreamedResponse::class, $response->baseResponse);
        $this->assertFalse($response->baseResponse->getContent());
        $this->assertArrayNotHasKey('download', $page->effects);

        return $response;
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
            'split_mode' => 'percentage', 'budget_id' => $budget->id, 'monthly_distribution' => true,
            'shares' => [['participant_id' => $first->id, 'percentage' => '55'], ['participant_id' => $second->id, 'percentage' => '45']],
            'price_changes' => [['month' => '2027-02', 'amount' => '20.01']], 'notes' => "First; line\nSecond \"line\"",
        ]);
        $this->expense($first, ['payer_id' => null, 'name' => 'Joint fee', 'amount_cents' => 499, 'interval_months' => 0]);

        $page = $this->download()->assertDownload('splitnest-expenses-2027-03-15.csv');
        $rows = $this->rows($page);

        $this->assertCount(3, $rows);
        $this->assertCount(17, $rows[0]);
        $this->assertSame([
            (string) $expense->id, 'Water; "München"', 'Jörg', '12.75', 'EUR', '3', '2027-01', '2027-12', '2027-04', '20.01',
            'Fixed percentages', 'Jörg (55%) | Sam (45%)', 'Travel', '', '2027-02: 20.01 EUR', "First; line\nSecond \"line\"", 'Monthly distribution',
        ], $rows[2]);
        $this->assertSame('Joint account', $rows[1][2]);
        $this->assertSame('4.99', $rows[1][3]);
        $this->assertSame('', $rows[1][8]);
        $this->assertSame('', $rows[1][9]);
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
            ->sortTable('name', 'desc')->set('tableRecordsPerPage', 10)->call('gotoPage', 2);
        $rows = $this->rows($this->download($page));

        $this->assertCount(13, $rows);
        $this->assertSame(array_map(fn (int $number): string => sprintf('Utility %02d', $number), range(12, 1)), array_column(array_slice($rows, 1), 1));
    }

    /** Download enough records to cross the generator's database batch boundary.
     * Expects every row exactly once through the native stream, with no Livewire download effect.
     */
    public function test_native_download_includes_records_across_database_batches(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $person = Participant::create(['name' => 'Alex']);
        for ($number = 1; $number <= 205; $number++) {
            $this->expense($person, ['name' => sprintf('Bill %03d', $number)]);
        }

        $rows = $this->rows($this->download());

        $this->assertCount(206, $rows);
        $this->assertSame(array_map(fn (int $number): string => sprintf('Bill %03d', $number), range(1, 205)), array_column(array_slice($rows, 1), 1));
    }

    /** Export mixed intervals with both grouping directions and explicitly disabled grouping.
     * Expects the same grouped order as the displayed table, with name sorting inside each group.
     */
    public function test_export_preserves_grouping_order_and_direction(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $person = Participant::create(['name' => 'Alex']);
        foreach ([['Zeta monthly', 1], ['Alpha yearly', 12], ['Gamma quarterly', 3], ['Beta monthly', 1]] as [$name, $interval]) {
            $this->expense($person, ['name' => $name, 'interval_months' => $interval]);
        }
        $cases = [
            'interval_months:asc' => ['Beta monthly', 'Zeta monthly', 'Gamma quarterly', 'Alpha yearly'],
            'interval_months:desc' => ['Alpha yearly', 'Gamma quarterly', 'Beta monthly', 'Zeta monthly'],
            '' => ['Alpha yearly', 'Beta monthly', 'Gamma quarterly', 'Zeta monthly'],
        ];

        foreach ($cases as $grouping => $expected) {
            $page = Livewire::test(ManageExpenses::class)->sortTable('name', 'asc')->set('tableGrouping', $grouping ?: null);
            $rows = $this->rows($this->download($page));

            $this->assertSame($expected, array_column(array_slice($rows, 1), 1));
            $this->assertSame($expected, $page->instance()->getFilteredSortedTableQuery()->pluck('name')->all());
        }
    }

    /** Export participant-name groups, including the joint account, in descending order.
     * Expects the native relationship grouping order to survive the separate HTTP request.
     */
    public function test_relationship_grouping_matches_the_displayed_table(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $first = Participant::create(['name' => 'Alex']);
        $second = Participant::create(['name' => 'Sam']);
        $this->expense($first, ['name' => 'Private A']);
        $this->expense($second, ['name' => 'Private S']);
        $this->expense($first, ['name' => 'Joint', 'payer_id' => null]);
        $page = Livewire::test(ManageExpenses::class)->set('tableGrouping', 'payer.name:desc');

        $rows = $this->rows($this->download($page));

        $this->assertSame(['Private S', 'Private A', 'Joint'], array_column(array_slice($rows, 1), 1));
    }

    /** Keep sorting by a normally hidden date column after the user makes it visible.
     * Expects the export's own table initialization to preserve that explicit sort choice.
     */
    public function test_export_sorts_by_an_explicitly_shown_optional_column(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $person = Participant::create(['name' => 'Alex']);
        $this->expense($person, ['name' => 'Later', 'start_month' => '2027-05']);
        $this->expense($person, ['name' => 'Earlier', 'start_month' => '2027-01']);
        $page = Livewire::test(ManageExpenses::class);
        $columns = $page->get('tableColumns');
        foreach ($columns as &$column) {
            if ($column['name'] === 'start_month') {
                $column['isToggled'] = true;
            }
        }
        unset($column);
        $page->set('tableColumns', $columns)->sortTable('start_month', 'asc');

        $rows = $this->rows($this->download($page));

        $this->assertSame(['Earlier', 'Later'], array_column(array_slice($rows, 1), 1));
    }

    /** Supply unsupported query controls that must not reach the resource's query builder.
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidTableStates(): array
    {
        return [
            'unknown sort column' => [['sort' => 'password:asc'], 'sort'],
            'invalid sort direction' => [['sort' => 'name:sideways'], 'sort'],
            'unknown grouping' => [['grouping' => 'notes:asc'], 'grouping'],
            'invalid grouping direction' => [['grouping' => 'payer.name:sideways'], 'grouping'],
            'array search' => [['search' => ['value']], 'search'],
            'excessive search' => [['search' => str_repeat('a', 1001)], 'search'],
            'array sort' => [['sort' => ['name:asc']], 'sort'],
            'array grouping' => [['grouping' => ['interval_months:asc']], 'grouping'],
            'nested payer' => [['filters' => ['payer' => ['value' => [1]]]], 'filters.payer.value'],
            'nonexistent payer' => [['filters' => ['payer' => ['value' => 999999]]], 'filters.payer.value'],
            'unknown joint account' => [['filters' => ['joint_account' => ['value' => 'external']]], 'filters.joint_account.value'],
            'extra filter properties' => [['filters' => ['payer' => ['value' => null, 'query' => 'injected']]], 'filters.payer'],
            'unknown filter' => [['filters' => ['sql' => ['value' => 'anything']]], 'filters'],
            'unknown split' => [['filters' => ['split_mode' => ['value' => 'unknown']]], 'filters.split_mode.value'],
            'invalid payer' => [['filters' => ['payer' => ['value' => 'not-an-id']]], 'filters.payer.value'],
        ];
    }

    /** Send malformed table state directly to the download endpoint as an administrator.
     * Expects validation errors and no attachment, instead of arbitrary query controls or an export.
     */
    #[DataProvider('invalidTableStates')]
    public function test_invalid_table_state_cannot_start_a_download(array $parameters, string $field): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        $this->getJson(route('expenses.export.csv', $parameters))
            ->assertUnprocessable()->assertJsonValidationErrors($field)->assertHeaderMissing('Content-Disposition');
    }

    /** Export an empty table with its normal download action.
     * Expects column headers and a valid downloadable CSV instead of an error or missing action.
     */
    public function test_empty_export_contains_column_headers(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        $page = $this->download();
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

        $page = $this->download();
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

        $page = $this->download();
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
        $url = $page->instance()->getAction('exportCsv')->getUrl();
        $admin->update(['is_admin' => false]);

        $this->get($url)->assertForbidden()->assertHeaderMissing('Content-Disposition');
    }

    /** Open the expense export's parent page without authentication.
     * Expects the normal login redirect rather than access to household cost data.
     */
    public function test_guests_cannot_access_the_expense_export_page(): void
    {
        $this->get(ExpenseResource::getUrl())->assertRedirect('/admin/login');
        $this->get(route('expenses.export.csv'))->assertRedirect('/admin/login');
    }

    /** Search for SQL-like text through the actual download URL.
     * Expects only the literal matching expense, with no broadened query or modified data.
     */
    public function test_sql_like_search_text_is_treated_as_literal_input(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $payer = Participant::create(['name' => 'Alex']);
        $name = "Needle' OR 1=1 --";
        $this->expense($payer, ['name' => $name]);
        $this->expense($payer, ['name' => 'Unrelated private bill']);

        $response = $this->get(route('expenses.export.csv', ['search' => $name]))->assertOk()->assertDownload();
        $rows = $this->rows($response);

        $this->assertCount(2, $rows);
        $this->assertSame($name, $rows[1][1]);
        $this->assertDatabaseCount('expenses', 2);
    }

    /** Exhaust one administrator's download quota, try a second administrator and advance the clock.
     * Expects HTTP 429 only for the exhausted account and successful downloads after the cooldown.
     */
    public function test_download_throttling_is_per_user_and_recovers_after_the_limit_window(): void
    {
        $this->travelTo(Carbon::parse('2027-01-01 12:00:00'));
        $first = User::factory()->create(['is_admin' => true]);
        $second = User::factory()->create(['is_admin' => true]);
        $this->actingAs($first);
        $url = route('expenses.export.csv');
        for ($request = 0; $request < 30; $request++) {
            $this->get($url)->assertOk()->assertDownload();
        }

        $this->get($url)->assertTooManyRequests()->assertHeaderMissing('Content-Disposition');
        $this->actingAs($second)->get($url)->assertOk()->assertDownload();
        $this->actingAs($first);
        $this->travel(61)->seconds();
        $this->get($url)->assertOk()->assertDownload();
    }
}
