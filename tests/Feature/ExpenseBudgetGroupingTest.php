<?php

namespace Tests\Feature;

use App\Filament\Resources\Expenses\Pages\ManageExpenses;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\Participant;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Verify combined budget grouping in the cost table and its CSV download. */
class ExpenseBudgetGroupingTest extends TestCase
{
    use RefreshDatabase;

    /** Configure the actual admin panel used by the expense resource. */
    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    /** Supply both ordering directions with unassigned costs always last.
     * @return array<string, array{string, list<string>}>
     */
    public static function directions(): array
    {
        return [
            'ascending' => ['asc', ['M bill', 'Z saving', 'A bill', 'Y saving', 'C bill', 'B unassigned', 'X unassigned']],
            'descending' => ['desc', ['C bill', 'A bill', 'Y saving', 'M bill', 'Z saving', 'B unassigned', 'X unassigned']],
        ];
    }

    /** Group spending and savings by pool identity, including duplicate names and missing assignments.
     * Expects contiguous groups in both directions and the identical order in the native CSV download.
     *
     * @param  list<string>  $expected
     */
    #[DataProvider('directions')]
    public function test_combined_groups_preserve_identity_and_export_order(string $direction, array $expected): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $payer = Participant::create(['name' => 'Alex']);
        $first = Budget::factory()->create(['name' => 'Alpha']);
        $second = Budget::factory()->create(['name' => 'Alpha']);
        $third = Budget::factory()->create(['name' => 'Zeta <script>alert(1)</script>']);
        foreach ([
            ['M bill', $first->id, null], ['Z saving', null, $first->id],
            ['A bill', $second->id, null], ['Y saving', null, $second->id],
            ['C bill', $third->id, null], ['B unassigned', null, null], ['X unassigned', null, null],
        ] as [$name, $budgetId, $savingsId]) {
            Expense::create([
                'name' => $name, 'payer_id' => $payer->id, 'amount_cents' => 1275,
                'split_mode' => 'personal', 'shares' => [['participant_id' => $payer->id]],
                'start_month' => '2027-01', 'interval_months' => 1,
                'budget_id' => $budgetId, 'savings_budget_id' => $savingsId,
            ]);
        }

        $page = Livewire::test(ManageExpenses::class)->sortTable('name', 'asc')
            ->set('tableGrouping', 'budget_pool:'.$direction)
            ->assertSee('Alpha')->assertSee('Zeta <script>alert(1)</script>')
            ->assertDontSee('Zeta <script>alert(1)</script>', false)->assertSee(__('expenses.without_budget'));
        $this->assertSame($expected, $page->instance()->getFilteredSortedTableQuery()->pluck('name')->all());
        $group = $page->instance()->getTableGrouping();
        $this->assertEqualsCanonicalizing(['M bill', 'Z saving'], $group->scopeQueryByKey(Expense::query(), (string) $first->id)->pluck('name')->all());
        $this->assertEqualsCanonicalizing(['B unassigned', 'X unassigned'], $group->scopeQueryByKey(Expense::query(), 'none')->pluck('name')->all());

        $this->assertSame([], $group->scopeQueryByKey(Expense::query(), '1 OR 1=1')->pluck('name')->all());
        $this->assertEqualsCanonicalizing(['B unassigned', 'X unassigned'], $group->scopeQueryByKey(Expense::query(), null)->pluck('name')->all());

        $response = $this->get($page->instance()->getAction('exportCsv')->getUrl())->assertOk()->assertDownload();
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, substr($response->streamedContent(), 3));
        rewind($stream);
        fgetcsv($stream, null, ';', '"', '');
        $names = [];
        while (($row = fgetcsv($stream, null, ';', '"', '')) !== false) {
            $names[] = $row[1];
        }
        fclose($stream);
        $this->assertSame($expected, $names);
    }
}
