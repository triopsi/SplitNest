<?php

namespace Tests\Feature;

use App\Events\MonthClosed;
use App\Filament\Pages\Settlement;
use App\Models\Expense;
use App\Models\Income;
use App\Models\MonthlyClosing;
use App\Models\Participant;
use App\Models\User;
use App\Services\CloseMonth;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as PdfDocument;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Live PDF previews preserve financial data and match recipient privacy rules without closing or mailing. */
class StatementPreviewTest extends TestCase
{
    use RefreshDatabase;

    /** Authenticate the administrator, freeze the clock and isolate all outgoing mail. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->travelTo(Carbon::parse('2027-01-20 12:00:00'));
        Mail::fake();
    }

    /** Create shared and private costs, with recipients whose generated mail would differ by preference.
     * @return array{Participant, Participant, Expense}
     */
    private function household(): array
    {
        $first = Participant::create(['name' => 'Alex', 'email' => 'alex@example.test']);
        $second = Participant::create(['name' => 'Sam', 'email' => 'sam@example.test', 'only_own_report' => true]);
        foreach ([$first, $second] as $person) {
            Income::create(['name' => 'Confidential salary', 'participant_id' => $person->id, 'amount_cents' => 100000, 'start_month' => '2027-01', 'interval_months' => 1]);
        }
        $expense = Expense::create(['name' => 'Shared bill', 'payer_id' => $first->id, 'amount_cents' => 10000, 'start_month' => '2027-01', 'interval_months' => 1, 'split_mode' => 'equal', 'shares' => [['participant_id' => $first->id], ['participant_id' => $second->id]]]);
        Expense::create(['name' => 'Private bill', 'payer_id' => $first->id, 'amount_cents' => 3000, 'start_month' => '2027-01', 'interval_months' => 1, 'split_mode' => 'personal', 'shares' => [['participant_id' => $first->id]]]);

        return [$first, $second, $expense];
    }

    /** Inspect actual template payloads while replacing only the external PDF conversion boundary. */
    private function capturePdf(callable $inspect, int $times = 1): void
    {
        $document = Mockery::mock(PdfDocument::class);
        Pdf::shouldReceive('loadView')->times($times)->withArgs(function (string $view, array $data) use ($inspect): bool {
            $inspect($view, $data);

            return true;
        })->andReturn($document);
        $document->shouldReceive('setPaper')->times($times)->with('a4')->andReturnSelf();
        $document->shouldReceive('setOption')->times($times)->with('isRemoteEnabled', false)->andReturnSelf();
        $document->shouldReceive('output')->times($times)->andReturn('%PDF-1.7 preview');
    }

    /** Generate a real draft PDF over HTTP.
     * Expects inline PDF bytes, private/no-store caching and no SQL writes, closing events or emails.
     */
    public function test_live_preview_is_a_real_inline_pdf_without_side_effects(): void
    {
        $this->household();
        Event::fake([MonthClosed::class]);
        DB::enableQueryLog();
        try {
            $response = $this->get(route('settlements.preview.pdf', ['month' => '2027-01']))
                ->assertOk()->assertHeader('Content-Type', 'application/pdf')
                ->assertHeader('Content-Disposition', 'inline; filename="splitnest-preview-2027-01.pdf"');
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertCount(0, array_filter($queries, fn (array $query): bool => preg_match('/^\s*(insert|update|delete|replace)\b/i', $query['query']) === 1));
        $this->assertDatabaseCount('monthly_closings', 0);
        Event::assertNotDispatched(MonthClosed::class);
        Mail::assertNothingSent();
    }

    /** Open a real personal preview through its native endpoint.
     * Expects a valid PDF for the restricted recipient and no persisted closing or outgoing mail.
     */
    public function test_personal_preview_renders_a_real_pdf(): void
    {
        [, $participant] = $this->household();

        $response = $this->get(route('settlements.participant.preview.pdf', ['month' => '2027-01', 'participant' => $participant]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertDatabaseCount('monthly_closings', 0);
        Mail::assertNothingSent();
    }

    /** Render a restricted recipient's preview through the same projection used for delivery.
     * Expects only their costs and directly involving payments, with a draft notice and no household secrets.
     */
    public function test_recipient_preview_respects_the_personal_statement_setting(): void
    {
        [, $second] = $this->household();
        $this->capturePdf(function (string $view, array $data): void {
            $this->assertSame('pdf.participant-closing', $view);
            $this->assertSame(['statement', 'preview'], array_keys($data));
            $this->assertTrue($data['preview']);
            $this->assertSame('Sam', $data['statement']['name']);
            $this->assertSame(5000, $data['statement']['outgoing_cents']);
            $this->assertSame('', $data['statement']['saved_on']);
            $html = view($view, $data)->render();
            $this->assertStringContainsString(e(__('pdf.preview.open')), $html);
            $this->assertStringNotContainsString('Private bill', $html);
            $this->assertStringNotContainsString('Confidential salary', $html);
        });

        $this->get(route('settlements.participant.preview.pdf', ['month' => '2027-01', 'participant' => $second]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->assertDatabaseCount('monthly_closings', 0);
        Mail::assertNothingSent();
    }

    /** Preview a recipient configured to receive the full report.
     * Expects the household template and a live, unsaved report instead of forcing a personal-only view.
     */
    public function test_full_report_recipient_receives_the_full_preview(): void
    {
        [$first] = $this->household();
        $this->capturePdf(function (string $view, array $data): void {
            $this->assertSame('pdf.closing', $view);
            $this->assertFalse($data['closing']->exists);
            $this->assertNull($data['closing']->closed_at);
            $this->assertSame(13000, $data['report']['total_expense_cents']);
            $html = view($view, $data)->render();
            $this->assertStringContainsString('Private bill', $html);
            $this->assertStringContainsString(e(__('pdf.preview.open')), $html);
            $this->assertStringNotContainsString('Binding monthly plan', $html);
        });

        $this->get(route('settlements.participant.preview.pdf', ['month' => '2027-01', 'participant' => $first]))->assertOk();
    }

    /** Preview, then close the unchanged month through the real closing service.
     * Expects the exact previewed report to become the snapshot and only the explicit close to dispatch an event.
     */
    public function test_previewed_values_match_the_final_closing_when_source_data_is_unchanged(): void
    {
        $this->household();
        Event::fake([MonthClosed::class]);
        $previewed = null;
        $this->capturePdf(function (string $view, array $data) use (&$previewed): void {
            $previewed = $data['report'];
        });
        $this->get(route('settlements.preview.pdf', ['month' => '2027-01']))->assertOk();
        Event::assertNotDispatched(MonthClosed::class);

        $closing = app(CloseMonth::class)->close('2027-01', auth()->id());

        $this->assertSame($previewed, $closing->snapshot);
        $this->assertDatabaseCount('monthly_closings', 1);
        Event::assertDispatchedTimes(MonthClosed::class, 1);
    }

    /** Reopen an unclosed month's preview after editing a bill.
     * Expects a fresh calculation on each request rather than a stored or cached preview report.
     */
    public function test_live_preview_reflects_subsequent_source_changes(): void
    {
        [, , $expense] = $this->household();
        $totals = [];
        $this->capturePdf(function (string $view, array $data) use (&$totals): void {
            $totals[] = $data['report']['total_expense_cents'];
        }, times: 2);
        $url = route('settlements.preview.pdf', ['month' => '2027-01']);
        $this->get($url)->assertOk();
        $expense->update(['amount_cents' => 20000]);

        $this->get($url)->assertOk();

        $this->assertSame([13000, 23000], $totals);
        $this->assertDatabaseCount('monthly_closings', 0);
        Mail::assertNothingSent();
    }

    /** Preview a month that was closed after its live values were calculated, then edit its source bill.
     * Expects the saved statement and saved timestamp, with no rewritten snapshot or repeated mail.
     */
    public function test_closed_month_preview_uses_the_frozen_snapshot(): void
    {
        [, , $expense] = $this->household();
        Event::fake([MonthClosed::class]);
        $closing = app(CloseMonth::class)->close('2027-01', auth()->id());
        $snapshot = $closing->snapshot;
        $expense->update(['amount_cents' => 90000]);
        $this->capturePdf(function (string $view, array $data): void {
            $this->assertSame(13000, $data['report']['total_expense_cents']);
            $this->assertTrue($data['closing']->exists);
            $this->assertStringContainsString(e(__('pdf.preview.closed')), view($view, $data)->render());
        });

        $this->get(route('settlements.preview.pdf', ['month' => '2027-01']))->assertOk();

        $this->assertSame($snapshot, $closing->fresh()->snapshot);
        Event::assertDispatchedTimes(MonthClosed::class, 1);
        Mail::assertNothingSent();
    }

    /** Request a closed month whose saved report is missing.
     * Expects HTTP 404 rather than silently replacing historical values with a live calculation.
     */
    public function test_closed_month_without_a_snapshot_is_not_reconstructed(): void
    {
        $this->household();
        $closing = MonthlyClosing::create(['month' => '2027-01', 'closed_at' => now(), 'snapshot' => []]);

        $this->get(route('settlements.preview.pdf', ['month' => '2027-01']))->assertNotFound();

        $this->assertSame([], $closing->fresh()->snapshot);
        $this->assertDatabaseCount('monthly_closings', 1);
        Mail::assertNothingSent();
    }

    /** Preview a month with a draft database row already present.
     * Expects the draft row to remain untouched and no additional closing to be inserted.
     */
    public function test_preview_does_not_update_an_existing_open_draft(): void
    {
        $this->household();
        $draft = MonthlyClosing::create(['month' => '2027-01']);
        $attributes = $draft->fresh()->getAttributes();

        $this->get(route('settlements.preview.pdf', ['month' => '2027-01']))->assertOk();

        $this->assertSame($attributes, $draft->fresh()->getAttributes());
        $this->assertDatabaseCount('monthly_closings', 1);
        Mail::assertNothingSent();
    }

    /** Follow the preview link with insufficient privileges.
     * Expects a login redirect for guests and HTTP 403 for members or revoked administrators.
     */
    public function test_preview_routes_require_current_administrator_access(): void
    {
        [, $second] = $this->household();
        $admin = auth()->user();
        $urls = [route('settlements.preview.pdf', ['month' => '2027-01']), route('settlements.participant.preview.pdf', ['month' => '2027-01', 'participant' => $second])];
        auth()->logout();
        foreach ($urls as $url) {
            $this->get($url)->assertRedirect('/admin/login');
        }
        $this->actingAs(User::factory()->create(['is_admin' => false]));
        foreach ($urls as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->actingAs($admin);
        $admin->update(['is_admin' => false]);
        foreach ($urls as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->assertDatabaseCount('monthly_closings', 0);
    }

    /** Choose a participant not included in the month or a participant ID that does not exist.
     * Expects HTTP 404 rather than generating an unrelated recipient report.
     */
    public function test_preview_rejects_participants_outside_the_selected_report(): void
    {
        $this->household();
        $archived = Participant::create(['name' => 'Archived']);
        $archived->forceFill(['archived_from_month' => '2027-01'])->save();

        foreach ([$archived->id, 999999] as $id) {
            $this->get(route('settlements.participant.preview.pdf', ['month' => '2027-01', 'participant' => $id]))->assertNotFound();
        }
        Mail::assertNothingSent();
    }

    /** Supply malformed or unsupported dates before PDF rendering.
     * Expects HTTP 404/422 and no closing records or mail.
     */
    #[DataProvider('invalidMonths')]
    public function test_invalid_preview_months_are_rejected(string $month, int $status): void
    {
        $this->household();

        $this->get(route('settlements.preview.pdf', ['month' => $month]))->assertStatus($status);

        $this->assertDatabaseCount('monthly_closings', 0);
        Mail::assertNothingSent();
    }

    /** Distinguish invalid route syntax from valid syntax outside the supported planning range.
     * @return array<string, array{string, int}>
     */
    public static function invalidMonths(): array
    {
        return ['invalid month' => ['2027-13', 404], 'not a month' => ['invalid', 404], 'before range' => ['1999-12', 422], 'after range' => ['2101-01', 422]];
    }

    /** Open a month whose income-weighted bill cannot be calculated.
     * Expects a readable, escaped error page and no silent close or email.
     */
    public function test_calculation_failures_show_a_useful_error_without_side_effects(): void
    {
        $person = Participant::create(['name' => 'Alex']);
        $name = '<script>alert("bill")</script>';
        Expense::create(['name' => $name, 'payer_id' => $person->id, 'amount_cents' => 10000, 'start_month' => '2027-01', 'interval_months' => 1, 'split_mode' => 'income', 'shares' => [['participant_id' => $person->id]]]);

        $this->get(route('settlements.preview.pdf', ['month' => '2027-01']))->assertUnprocessable()
            ->assertSee(__('pdf.preview.error'))->assertSee($name)->assertDontSee($name, false);

        $this->assertDatabaseCount('monthly_closings', 0);
        Mail::assertNothingSent();
    }

    /** Open and switch the monthly dashboard with two participants.
     * Expects native new-tab links for the household and recipients, updated to the selected month.
     */
    public function test_dashboard_offers_month_specific_preview_links(): void
    {
        [$first, $second] = $this->household();
        $page = Livewire::test(Settlement::class, ['month' => '2027-01']);
        $page->assertSee(__('settlement.preview.label'))->assertSee('target="_blank"', false);
        foreach ([$first, $second] as $person) {
            $page->assertSee(route('settlements.participant.preview.pdf', ['month' => '2027-01', 'participant' => $person]), false);
        }
        $page->call('selectMonth', '2027-02')
            ->assertSee(route('settlements.preview.pdf', ['month' => '2027-02']), false)
            ->assertDontSee(route('settlements.preview.pdf', ['month' => '2027-01']), false);
    }
}
