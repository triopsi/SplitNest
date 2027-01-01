<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\Expense;
use App\Models\Income;
use App\Models\MonthlyClosing;
use App\Models\Participant;
use App\Models\User;
use App\Services\ExpenseCsvImport;
use App\Services\ExpenseCsvReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** CSV imports cover bounded parsing, explicit references, matching, atomic changes and frozen statement isolation. */
class ExpenseCsvImportTest extends TestCase
{
    use RefreshDatabase;

    /** Create the authorized household used by each independent import scenario. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Participant::create(['name' => 'Alex']);
    }

    /** Produce real quoted CSV with canonical headers and useful default values.
     * @param  list<array<string, string>>  $rows
     */
    private function csv(array $rows = [[]], string $delimiter = ';'): string
    {
        $stream = fopen('php://temp', 'w+b');
        fputcsv($stream, ExpenseCsvImport::FIELDS, $delimiter, '"', '');
        foreach ($rows as $overrides) {
            $row = ['name' => 'Internet', 'payer' => 'Alex', 'amount' => '12,50', 'interval' => '1', 'start' => '2027-01', 'split' => 'personal', 'shares' => 'Alex', ...$overrides];
            fputcsv($stream, array_map(fn (string $field): string => $row[$field] ?? '', ExpenseCsvImport::FIELDS), $delimiter, '"', '');
        }
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return $csv;
    }

    /** Map the actual CSV and explicitly approve unique local reference suggestions.
     * @return array{array<string, string>, array<string, string>, array<string, mixed>}
     */
    private function plan(string $csv, string $mode = 'new', string $delimiter = ';'): array
    {
        $service = app(ExpenseCsvImport::class);
        $document = app(ExpenseCsvReader::class)->read($csv, $delimiter);
        $columns = $service->columns($document['headers']);
        $references = array_map(fn (array $reference): string => $reference['suggested'], $service->references($document, $columns));

        return [$columns, $references, $service->preview(auth()->user(), $csv, $columns, $references, $mode, $delimiter)];
    }

    /** Apply exactly the previously inspected plan for the current authenticated administrator.
     * @param  array{array<string, string>, array<string, string>, array<string, mixed>}  $prepared
     * @return array<string, int>
     */
    private function apply(string $csv, array $prepared, string $mode = 'new', bool $confirmed = false, string $delimiter = ';'): array
    {
        return app(ExpenseCsvImport::class)->apply(auth()->user(), $csv, $prepared[0], $prepared[1], $mode, $prepared[2]['digest'], $confirmed, $delimiter);
    }

    /** Create an existing local cost whose foreign-looking CSV IDs must never be treated as its identity.
     * @param  array<string, mixed>  $overrides
     */
    private function existing(array $overrides = []): Expense
    {
        $person = Participant::firstOrFail();

        return Expense::create(['name' => 'Internet', 'payer_id' => $person->id, 'amount_cents' => 999, 'interval_months' => 1, 'start_month' => '2027-01', 'split_mode' => 'personal', 'shares' => [['participant_id' => $person->id]], ...$overrides]);
    }

    /** Preview normal quoted rows without writing; applying must preserve literal text and exact cents. */
    public function test_preview_is_read_only_and_append_preserves_quoted_literal_text(): void
    {
        $csv = "\xEF\xBB\xBF".$this->csv([['name' => '=SUM(1;2)', 'notes' => "Text; \"quoted\"\n<script>alert(1)</script>"]]);
        $prepared = $this->plan($csv, 'all');
        $this->assertDatabaseCount('expenses', 0);
        $this->assertSame(1, $prepared[2]['counts']['create']);

        $this->apply($csv, $prepared, 'all');

        $expense = Expense::sole();
        $this->assertSame('=SUM(1;2)', $expense->name);
        $this->assertSame("Text; \"quoted\"\n<script>alert(1)</script>", $expense->notes);
        $this->assertSame(1250, $expense->amount_cents);
    }

    /** New-only mode must skip existing identities and identical repeated input without updating either. */
    public function test_only_new_preserves_existing_matches_and_skips_identical_input_duplicates(): void
    {
        $existing = $this->existing();
        $before = $existing->fresh()->getRawOriginal();
        $csv = $this->csv([[], ['name' => 'Water'], ['name' => 'Water']]);
        $prepared = $this->plan($csv);
        $this->assertSame(['skip', 'create', 'skip'], array_column($prepared[2]['rows'], 'action'));

        $this->apply($csv, $prepared);

        $this->assertDatabaseCount('expenses', 2);
        $this->assertSame($before, $existing->fresh()->getRawOriginal());
    }

    /** Append-all intentionally creates distinct records even if both input and existing identities repeat. */
    public function test_append_all_creates_every_row_including_deliberate_duplicates(): void
    {
        $this->existing();
        $csv = $this->csv([[], []]);
        $this->apply($csv, $this->plan($csv, 'all'), 'all');

        $this->assertDatabaseCount('expenses', 3);
        $this->assertSame([999, 1250, 1250], Expense::orderBy('id')->pluck('amount_cents')->all());
    }

    /** Replacement must retain uniquely matched IDs/reimbursements and remove only unmatched unlinked costs. */
    public function test_replacement_retains_linked_matches_and_saved_snapshots(): void
    {
        $existing = $this->existing();
        $removed = $this->existing(['name' => 'Old expense']);
        $income = Income::create(['name' => 'Refund', 'participant_id' => Participant::first()->id, 'expense_id' => $existing->id, 'amount_cents' => 100, 'interval_months' => 1, 'start_month' => '2027-01']);
        $closing = MonthlyClosing::create(['month' => '2027-01', 'closed_at' => now(), 'closed_by' => auth()->id(), 'snapshot' => ['costs' => [['name' => 'Frozen original', 'amount_cents' => 999]]]]);
        $snapshot = $closing->fresh()->getRawOriginal();
        $csv = $this->csv([[], ['name' => 'New expense']]);
        $prepared = $this->plan($csv, 'replace');
        $this->assertSame([$removed->id], array_column($prepared[2]['removals'], 'id'));

        $this->apply($csv, $prepared, 'replace', true);

        $this->assertSame(1250, $existing->fresh()->amount_cents);
        $this->assertSame($existing->id, $income->fresh()->expense_id);
        $this->assertModelMissing($removed);
        $this->assertDatabaseCount('expenses', 2);
        $this->assertSame($snapshot, $closing->fresh()->getRawOriginal());
    }

    /** Replacing must reject a linked removal before updating any other cost. */
    public function test_linked_removal_blocks_the_entire_replacement(): void
    {
        $existing = $this->existing();
        Income::create(['name' => 'Refund', 'participant_id' => Participant::first()->id, 'expense_id' => $existing->id, 'amount_cents' => 100, 'interval_months' => 1, 'start_month' => '2027-01']);
        $csv = $this->csv([['name' => 'Renamed bill']]);
        $prepared = $this->plan($csv, 'replace');
        $this->assertTrue($prepared[2]['removals'][0]['blocked']);
        $this->assertNotEmpty($prepared[2]['errors']);

        try {
            $this->apply($csv, $prepared, 'replace', true);
            $this->fail('Protected references must reject replacement.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('expenses', 1);
            $this->assertSame(999, $existing->fresh()->amount_cents);
        }
    }

    /** Missing replacement confirmation must leave the entire cost list untouched. */
    public function test_replacement_requires_explicit_confirmation(): void
    {
        $this->existing();
        $csv = $this->csv();
        try {
            $this->apply($csv, $this->plan($csv, 'replace'), 'replace');
            $this->fail('Confirmation is required.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('confirmed', $exception->errors());
            $this->assertSame(999, Expense::sole()->amount_cents);
        }
    }

    /** Existing duplicate identities must be explained as ambiguous instead of silently picking an ID. */
    public function test_ambiguous_existing_and_conflicting_input_matches_are_rejected(): void
    {
        $this->existing();
        $this->existing();
        $csv = $this->csv();
        foreach (['new', 'replace'] as $mode) {
            $prepared = $this->plan($csv, $mode);
            $this->assertSame(1, $prepared[2]['counts']['error']);
        }
        Expense::query()->delete();
        $conflicting = $this->csv([[], ['amount' => '45']]);
        foreach (['new', 'replace'] as $mode) {
            $this->assertSame(1, $this->plan($conflicting, $mode)[2]['counts']['error']);
        }
        $this->assertSame(0, $this->plan($conflicting, 'all')[2]['counts']['error']);
    }

    /** A later household edit must invalidate a confirmed preview rather than applying stale replacements. */
    public function test_changed_household_state_invalidates_the_preview(): void
    {
        $existing = $this->existing();
        $csv = $this->csv();
        $prepared = $this->plan($csv, 'replace');
        $existing->update(['amount_cents' => 888]);
        try {
            $this->apply($csv, $prepared, 'replace', true);
            $this->fail('Stale previews must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('preview', $exception->errors());
            $this->assertSame(888, $existing->fresh()->amount_cents);
        }
    }

    /** An unexpected write failure after an earlier inserted row must roll back every record. */
    public function test_failed_write_rolls_back_the_whole_transaction(): void
    {
        $this->existing();
        $csv = $this->csv([['name' => 'First'], ['name' => 'Second']]);
        $prepared = $this->plan($csv, 'all');
        Event::listen('eloquent.created: '.Expense::class, function (Expense $expense): void {
            if ($expense->name === 'Second') {
                throw new RuntimeException('Simulated storage failure');
            }
        });
        try {
            $this->apply($csv, $prepared, 'all');
            $this->fail('The second write should fail.');
        } catch (RuntimeException) {
            $this->assertDatabaseCount('expenses', 1);
            $this->assertSame('Internet', Expense::sole()->name);
        }
    }

    /** A failure during removal must roll back prior replacement updates and creations as well as the deletion. */
    public function test_failed_replacement_removal_rolls_back_updates_and_insertions(): void
    {
        $existing = $this->existing();
        $removed = $this->existing(['name' => 'Obsolete']);
        $csv = $this->csv([[], ['name' => 'New cost']]);
        $prepared = $this->plan($csv, 'replace');
        Event::listen('eloquent.deleting: '.Expense::class, function (): void {
            throw new RuntimeException('Simulated removal failure');
        });
        try {
            $this->apply($csv, $prepared, 'replace', true);
            $this->fail('Removal failure must roll back the whole import.');
        } catch (RuntimeException) {
            $this->assertSame(999, $existing->fresh()->amount_cents);
            $this->assertModelExists($removed);
            $this->assertDatabaseCount('expenses', 2);
        }
    }

    /** Round-trip every installed export language, even when importing in a different UI language. */
    #[DataProvider('locales')]
    public function test_export_round_trip_preserves_configuration_and_ignores_foreign_ids(string $locale): void
    {
        auth()->user()->update(['locale' => $locale]);
        app()->setLocale($locale);
        $person = Participant::first();
        $second = Participant::create(['name' => 'Jörg']);
        $budget = Budget::factory()->create(['name' => 'Family']);
        $expense = $this->existing(['name' => 'Quoted; "cost"', 'payer_id' => null, 'amount_cents' => 12345, 'interval_months' => 6, 'monthly_distribution' => true, 'split_mode' => 'percentage', 'shares' => [['participant_id' => $person->id, 'percentage' => '60'], ['participant_id' => $second->id, 'percentage' => '40']], 'price_changes' => [['month' => '2027-03', 'amount' => '200.25']], 'budget_id' => $budget->id]);
        $csv = $this->get(route('expenses.export.csv'))->assertOk()->streamedContent();
        $csv = str_replace("\n".$expense->id.';', "\n999999;", $csv);
        Expense::query()->delete();
        $document = app(ExpenseCsvReader::class)->read($csv, ';');
        $this->assertSame(trans('expenses.export.columns.name', [], $locale), $document['headers'][1]);
        $this->assertSame('EUR', $document['rows'][0]['cells'][4]);

        app()->setLocale($locale === 'en' ? 'de' : 'en');
        $prepared = $this->plan($csv);
        $this->assertNotContains('', $prepared[0]);
        $this->assertContains('joint', $prepared[1]);
        $this->assertSame(1, $prepared[2]['counts']['create']);
        $this->apply($csv, $prepared);

        $imported = Expense::sole();
        $this->assertNotSame(999999, $imported->id);
        $this->assertNull($imported->payer_id);
        $this->assertSame(12345, $imported->amount_cents);
        $this->assertTrue($imported->monthly_distribution);
        $this->assertSame(6, $imported->interval_months);
        $this->assertSame('percentage', $imported->split_mode);
        $this->assertSame($budget->id, $imported->budget_id);
        $this->assertSame([['month' => '2027-03', 'amount' => '200.25']], $imported->price_changes);
        $this->assertSame([['participant_id' => $person->id, 'percentage' => '60.00'], ['participant_id' => $second->id, 'percentage' => '40.00']], $imported->shares);
    }

    /** Discover installed translation directories before PHPUnit boots Laravel. New locales receive the same test.
     * @return array<string, array{string}>
     */
    public static function locales(): array
    {
        $locales = [];
        foreach (glob(dirname(__DIR__, 2).'/lang/*', GLOB_ONLYDIR) ?: [] as $directory) {
            $locale = basename($directory);
            $locales[$locale] = [$locale];
        }

        return $locales;
    }

    /** Ambiguous translated labels must not silently choose the wrong allocation rule. */
    public function test_ambiguous_translated_split_is_rejected_but_canonical_value_remains_valid(): void
    {
        Lang::addLines(['expenses.modes.equal' => 'Duplicated choice', 'expenses.modes.personal' => 'Duplicated choice'], 'de');
        $csv = $this->csv([['split' => 'Duplicated choice']]);
        $this->assertArrayHasKey('split_mode', $this->plan($csv)[2]['rows'][0]['errors']);
        $this->assertSame(1, $this->plan($this->csv([['split' => 'personal']]))[2]['counts']['create']);
        $this->assertDatabaseCount('expenses', 0);
    }

    /** A translated joint-account label shared by a person's name requires an explicit payer choice. */
    public function test_joint_account_label_matching_a_person_is_not_suggested(): void
    {
        $label = trans('expenses.joint_account.name', [], 'de');
        Participant::create(['name' => $label]);
        $csv = $this->csv([['payer' => $label]]);
        $document = app(ExpenseCsvReader::class)->read($csv, ';');
        $service = app(ExpenseCsvImport::class);
        $references = $service->references($document, $service->columns($document['headers']));
        $payer = collect($references)->firstWhere('kind', 'payer');
        $this->assertSame('', $payer['suggested']);
    }

    /** Exercise application-level validation rather than bypassing normal amount, schedule and allocation rules.
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidRows(): array
    {
        return [
            'negative amount' => [['amount' => '-1'], 'amount'],
            'too many decimals' => [['amount' => '1.234'], 'amount'],
            'currency' => [['currency' => 'USD'], 'currency'],
            'invalid interval' => [['interval' => '2'], 'interval'],
            'invalid first month' => [['start' => '2027-13'], 'start_month'],
            'end before start' => [['end' => '2026-01'], 'end_month'],
            'distribution for monthly bill' => [['accounting' => 'monthly'], 'monthly_distribution'],
            'unknown calculation' => [['accounting' => 'unknown'], 'accounting'],
            'invalid split' => [['split' => 'unknown'], 'split_mode'],
            'missing shares' => [['shares' => ''], 'shares'],
            'wrong percentages' => [['split' => 'percentage', 'shares' => 'Alex (90%)'], 'shares'],
            'duplicate percentages' => [['split' => 'percentage', 'shares' => 'Alex (50%) | Alex (50%)'], 'shares.0.participant_id'],
            'malformed price' => [['prices' => '2027-03: tomorrow'], 'price_changes'],
            'price before start' => [['prices' => '2026-01: 20 EUR'], 'price_changes.0.month'],
            'missing person' => [['payer' => 'Missing person'], 'payer'],
            'missing budget' => [['budget' => 'Missing budget'], 'budget'],
        ];
    }

    /** Invalid rows must be visible in the preview and prevent otherwise valid rows from being applied. */
    #[DataProvider('invalidRows')]
    public function test_invalid_row_blocks_every_write(array $changes, string $field): void
    {
        $csv = $this->csv([['name' => 'Valid first row'], $changes]);
        $prepared = $this->plan($csv);
        $this->assertArrayHasKey($field, $prepared[2]['rows'][1]['errors']);
        try {
            $this->apply($csv, $prepared);
            $this->fail('Invalid rows must prevent all writes.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('expenses', 0);
        }
    }

    /** Reject structurally unsafe or unbounded CSV inputs before row validation.
     * @return array<string, array{string}>
     */
    public static function malformedCsv(): array
    {
        return [
            'unclosed quote' => ["name;payer\n\"bad;Alex"],
            'stray quote' => ["name;payer\nba\"d;Alex"],
            'text after quote' => ["name;payer\n\"bad\"x;Alex"],
            'different column count' => ["name;payer\nbad;Alex;extra"],
            'duplicate headers' => ["name;name\nx;y"],
            'empty dataset' => ["name;payer\n"],
            'NUL byte' => ["name;payer\n\0;Alex"],
            'invalid encoding' => ["name;payer\n\xff;Alex"],
            'oversized file' => [str_repeat('a', ExpenseCsvReader::MAX_BYTES + 1)],
            'too many rows' => ["name\n".str_repeat("a\n", 501)],
            'oversized cell' => ["name\n".str_repeat('a', 16385)],
        ];
    }

    /** Malformed structure must surface a file error without changing the existing household. */
    #[DataProvider('malformedCsv')]
    public function test_malformed_csv_is_rejected_without_writes(string $csv): void
    {
        $this->expectException(ValidationException::class);
        app(ExpenseCsvReader::class)->read($csv);
    }

    /** Duplicate participant names and numeric foreign labels need explicit mapping to a chosen local participant. */
    public function test_ambiguous_and_foreign_references_are_never_inferred_from_ids(): void
    {
        $second = Participant::create(['name' => 'Alex']);
        $csv = $this->csv();
        [$columns, $references, $preview] = $this->plan($csv);
        $this->assertSame(1, $preview['counts']['error']);
        foreach ($references as &$value) {
            $value = (string) $second->id;
        }
        unset($value);
        $preview = app(ExpenseCsvImport::class)->preview(auth()->user(), $csv, $columns, $references, 'new');
        $this->apply($csv, [$columns, $references, $preview]);
        $this->assertSame($second->id, Expense::sole()->payer_id);
        $foreign = $this->csv([['name' => 'Foreign', 'payer' => (string) $second->id]]);
        $this->assertSame(1, $this->plan($foreign)[2]['counts']['error']);
    }

    /** Case/whitespace identity matching must skip an existing cost while a different schedule creates a new one. */
    public function test_matching_uses_name_payer_start_and_interval_without_csv_ids(): void
    {
        $existing = $this->existing();
        $csv = $this->csv([['name' => ' INTERNET '], ['interval' => '3'], ['start' => '2027-02']]);
        $prepared = $this->plan($csv);
        $this->assertSame(['skip', 'create', 'create'], array_column($prepared[2]['rows'], 'action'));
        $this->apply($csv, $prepared);
        $this->assertDatabaseCount('expenses', 3);
        $this->assertSame(999, $existing->fresh()->amount_cents);
    }

    /** Column mapping must reject missing required fields, reused source columns and nonexistent indices. */
    public function test_invalid_column_mappings_cannot_produce_a_plan(): void
    {
        $csv = $this->csv();
        [$columns, $references] = $this->plan($csv);
        foreach ([['name' => ''], ['amount' => $columns['name']], ['notes' => '999']] as $changes) {
            try {
                app(ExpenseCsvImport::class)->preview(auth()->user(), $csv, [...$columns, ...$changes], $references, 'new');
                $this->fail('Invalid mapping must be rejected.');
            } catch (ValidationException) {
                $this->assertDatabaseCount('expenses', 0);
            }
        }
    }

    /** Reassigned reference input must invalidate the old preview instead of silently changing its payer. */
    public function test_changed_assignments_invalidate_the_accepted_plan(): void
    {
        $other = Participant::create(['name' => 'Sam']);
        $csv = $this->csv();
        [$columns, $references, $preview] = $this->plan($csv);
        foreach ($references as &$value) {
            $value = (string) $other->id;
        }
        unset($value);
        try {
            $this->apply($csv, [$columns, $references, $preview]);
            $this->fail('Assignments must be reviewed again.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('preview', $exception->errors());
            $this->assertDatabaseCount('expenses', 0);
        }
    }

    /** A savings destination must use a private payer and cannot replace a cost linked to reimbursements. */
    public function test_savings_and_archived_participant_rules_are_enforced(): void
    {
        Budget::factory()->create(['name' => 'Savings']);
        $joint = $this->csv([['payer' => 'joint', 'savings' => 'Savings']]);
        $this->assertArrayHasKey('savings_budget_id', $this->plan($joint)[2]['rows'][0]['errors']);
        $existing = $this->existing();
        Income::create(['name' => 'Refund', 'participant_id' => Participant::first()->id, 'expense_id' => $existing->id, 'amount_cents' => 100, 'interval_months' => 1, 'start_month' => '2027-01']);
        $savings = $this->csv([['savings' => 'Savings']]);
        $this->assertArrayHasKey('savings_budget_id', $this->plan($savings, 'replace')[2]['rows'][0]['errors']);
        $archived = Participant::create(['name' => 'Former member']);
        DB::table('participants')->where('id', $archived->id)->update(['archived_from_month' => '2027-01']);
        $csv = $this->csv([['payer' => 'Former member', 'shares' => 'Former member']]);
        $this->assertSame(1, $this->plan($csv)[2]['counts']['error']);
    }

    /** The service boundary must also enforce administrator permissions independently of the page. */
    public function test_service_cannot_import_for_a_non_administrator(): void
    {
        $actor = User::factory()->create(['is_admin' => false]);
        $csv = $this->csv();
        $prepared = $this->plan($csv);
        try {
            app(ExpenseCsvImport::class)->apply($actor, $csv, $prepared[0], $prepared[1], 'new', $prepared[2]['digest']);
            $this->fail('Non-admin writes must be refused.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
            $this->assertDatabaseCount('expenses', 0);
        }
    }

    /** Alternative spreadsheet column names and comma separators can be assigned explicitly. */
    public function test_custom_column_mapping_and_comma_separator(): void
    {
        $csv = "Title,Who,Euros,Rhythm,From,Rule,People\nInternet,Alex,\"12,50\",1,2027-01,personal,Alex\n";
        $document = app(ExpenseCsvReader::class)->read($csv, ',');
        $columns = array_combine(ExpenseCsvImport::REQUIRED, array_map(strval(...), range(0, 6)));
        $references = array_map(fn (array $reference): string => $reference['suggested'], app(ExpenseCsvImport::class)->references($document, $columns));
        $preview = app(ExpenseCsvImport::class)->preview(auth()->user(), $csv, $columns, $references, 'new', ',');

        $this->apply($csv, [$columns, $references, $preview], delimiter: ',');

        $this->assertSame(1250, Expense::sole()->amount_cents);
    }
}
