<?php

namespace Tests\Feature;

use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Expenses\Pages\ImportExpenses;
use App\Filament\Resources\Expenses\Pages\ManageExpenses;
use App\Models\Expense;
use App\Models\Participant;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/** Exercise the real administrator CSV workflow, including cancellation, preview integrity and upload boundaries. */
class ExpenseCsvImportPageTest extends TestCase
{
    use RefreshDatabase;

    /** Configure the actual panel used for resource routes and confirmation actions. */
    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    /** Create the authorized household and submit a real temporary CSV upload through Livewire. */
    private function upload(string $name = 'Internet'): Testable
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Participant::create(['name' => 'Alex']);
        $csv = "name;payer;amount;interval;start;split;shares\n{$name};Alex;12,50;1;2027-01;personal;Alex\n";

        return Livewire::test(ImportExpenses::class)
            ->set('file', UploadedFile::fake()->createWithContent('costs.csv', $csv))
            ->call('readFile')->assertHasNoErrors();
    }

    /** Guests and ordinary users must never reach the native administrator import page. */
    public function test_native_route_requires_an_authenticated_administrator(): void
    {
        $this->get(ExpenseResource::getUrl('import'))->assertRedirect('/admin/login');
        $this->actingAs(User::factory()->create(['is_admin' => false]));
        $this->get(ExpenseResource::getUrl('import'))->assertForbidden();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->get(ExpenseResource::getUrl('import'))->assertOk()->assertSee(__('csv-import.title'));
        $this->assertDatabaseCount('expenses', 0);
    }

    /** Costs must expose a native import link that keeps safe new-only mode selected by default. */
    public function test_cost_list_links_to_a_safe_default_import_page(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $page = Livewire::test(ManageExpenses::class);
        $this->assertSame(ExpenseResource::getUrl('import'), $page->instance()->getAction('importCsv')->getUrl());
        Livewire::test(ImportExpenses::class)->assertSet('mode', 'new')->assertSet('preview', null);
    }

    /** Upload, map, preview and confirm through the real action; only confirmation may persist the cost. */
    public function test_upload_mapping_preview_and_confirmation_import_the_cost(): void
    {
        $page = $this->upload()->call('mapReferences')->assertHasNoErrors()
            ->assertSet('referencesMapped', true)->call('previewImport')->assertHasNoErrors()
            ->assertSet('preview.counts.create', 1);
        $this->assertDatabaseCount('expenses', 0);
        $source = $page->get('file');
        $storage = FileUploadConfiguration::storage();
        $path = FileUploadConfiguration::path($source->getFilename(), false);
        $storage->assertExists([$path, $path.'.json']);
        $token = $page->get('token');

        $page->callAction('applyImport')->assertHasNoErrors()->assertRedirect(ExpenseResource::getUrl());

        $storage->assertMissing([$path, $path.'.json']);
        $this->assertNull(session()->get('expense-csv-import.'.auth()->id().'.'.$token));

        $this->assertDatabaseCount('expenses', 1);
        $this->assertSame(1250, Expense::sole()->amount_cents);
    }

    /** A storage failure after commit must be reported without falsely reporting a failed import. */
    public function test_cleanup_failure_does_not_invalidate_a_committed_import(): void
    {
        $page = $this->upload()->call('mapReferences')->call('previewImport')->assertHasNoErrors();
        $token = $page->get('token');
        $path = FileUploadConfiguration::path($page->get('file')->getFilename(), false);
        $storage = FileUploadConfiguration::storage();
        $failingStorage = Mockery::mock($storage);
        $failingStorage->shouldReceive('delete')->once()->with([$path, $path.'.json'])->andReturn(false);
        Storage::set(FileUploadConfiguration::disk(), $failingStorage);
        Exceptions::fake();

        $page->callAction('applyImport')->assertHasNoErrors()->assertRedirect(ExpenseResource::getUrl());

        $this->assertDatabaseCount('expenses', 1);
        $this->assertNull(session()->get('expense-csv-import.'.auth()->id().'.'.$token));
        $storage->assertExists([$path, $path.'.json']);
        Exceptions::assertReported(RuntimeException::class);
    }

    /** Reading, mapping and cancelling must leave the entire household unchanged and discard the draft. */
    public function test_cancellation_discards_the_draft_without_importing(): void
    {
        $page = $this->upload()->call('mapReferences')->call('previewImport')->assertHasNoErrors();
        $token = $page->get('token');
        $storage = FileUploadConfiguration::storage();
        $path = FileUploadConfiguration::path($page->get('file')->getFilename(), false);
        $storage->assertExists([$path, $path.'.json']);
        $unrelatedPath = FileUploadConfiguration::path('unrelated.csv', false);
        $storage->put($unrelatedPath, 'another draft');

        $page->call('cancelImport')->assertRedirect(ExpenseResource::getUrl());

        $this->assertDatabaseCount('expenses', 0);
        $this->assertNull(session()->get('expense-csv-import.'.auth()->id().'.'.$token));
        $storage->assertMissing([$path, $path.'.json']);
        $storage->assertExists($unrelatedPath);
    }

    /** Cancelling a component from another authenticated user must not delete its source. */
    public function test_another_administrator_cannot_delete_someone_elses_draft(): void
    {
        $page = $this->upload();
        $storage = FileUploadConfiguration::storage();
        $path = FileUploadConfiguration::path($page->get('file')->getFilename(), false);
        $storage->assertExists([$path, $path.'.json']);
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        $page->call('cancelImport')->assertRedirect(ExpenseResource::getUrl());

        $storage->assertExists([$path, $path.'.json']);
        $this->assertDatabaseCount('expenses', 0);
    }

    /** Cancelling an expired upload must be harmless and clear its former draft. */
    public function test_cancel_clears_an_already_missing_source(): void
    {
        $page = $this->upload();
        $token = $page->get('token');
        $source = $page->get('file');
        $storage = FileUploadConfiguration::storage();
        $path = FileUploadConfiguration::path($source->getFilename(), false);
        $source->delete();

        $page->call('cancelImport')->assertRedirect(ExpenseResource::getUrl());

        $storage->assertMissing([$path, $path.'.json']);
        $this->assertNull(session()->get('expense-csv-import.'.auth()->id().'.'.$token));
        $this->assertDatabaseCount('expenses', 0);
    }

    /** A forged apply action without a preview must fail even when called directly by an administrator. */
    public function test_apply_without_preview_is_rejected(): void
    {
        $this->upload()->callAction('applyImport')->assertHasErrors(['preview']);
        $this->assertDatabaseCount('expenses', 0);
    }

    /** A mode change invalidates the accepted plan and cannot silently turn a safe import into replacement. */
    public function test_changing_mode_invalidates_the_server_side_preview(): void
    {
        $this->upload()->call('mapReferences')->call('previewImport')->assertHasNoErrors()
            ->set('mode', 'replace')->assertSet('preview', null)
            ->callAction('applyImport', ['confirmed' => true])->assertHasErrors(['preview']);
        $this->assertDatabaseCount('expenses', 0);
    }

    /** Browser-controlled locked preview data must never be accepted as an executable import plan. */
    public function test_preview_cannot_be_overwritten_by_the_client(): void
    {
        $page = $this->upload()->call('mapReferences')->call('previewImport');
        $this->expectException(CannotUpdateLockedPropertyException::class);
        $page->set('preview.digest', str_repeat('0', 64));
    }

    /** Replacement needs an additional explicit acknowledgement beyond submitting its action. */
    public function test_replacement_checkbox_is_required_before_any_write(): void
    {
        $page = $this->upload()->call('mapReferences')->set('mode', 'replace')
            ->call('previewImport')->assertHasNoErrors();
        $page->mountAction('applyImport')->callMountedAction()->assertHasActionErrors(['confirmed']);
        $this->assertDatabaseCount('expenses', 0);

        $page->setActionData(['confirmed' => true])->callMountedAction()
            ->assertHasNoActionErrors()->assertRedirect(ExpenseResource::getUrl());
        $this->assertDatabaseCount('expenses', 1);
    }

    /** Readable error previews must also work if every reference field is blank instead of hiding the next step. */
    public function test_blank_reference_values_produce_a_blocked_preview(): void
    {
        $page = $this->upload()->set('file', UploadedFile::fake()->createWithContent('empty-values.csv', "name;payer;amount;interval;start;split;shares\nMissing;;12;1;2027-01;personal;\n"))
            ->call('readFile')->call('mapReferences')->assertSet('referencesMapped', true)
            ->call('previewImport')->assertHasNoErrors()->assertSet('preview.counts.error', 1);
        $page->callAction('applyImport')->assertHasErrors(['preview']);
        $this->assertDatabaseCount('expenses', 0);
    }

    /** Upload validation must reject large files, unexpected extensions and malformed CSV before creating a draft. */
    public function test_invalid_uploads_are_rejected_without_writing(): void
    {
        $page = $this->upload();
        $page->set('file', UploadedFile::fake()->createWithContent('costs.php', '<?php echo 1;'))->call('readFile')->assertHasErrors(['file']);
        $page->set('file', UploadedFile::fake()->create('costs.csv', 1025, 'text/csv'))->call('readFile')->assertHasErrors(['file']);
        $page->set('file', UploadedFile::fake()->createWithContent('costs.csv', "name;payer\n\"broken"))->call('readFile')->assertHasErrors(['file']);
        $this->assertDatabaseCount('expenses', 0);
    }

    /** Direct component calls by guests or non-admins must fail just like the normal resource route. */
    public function test_livewire_import_page_rejects_non_administrators(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => false]));
        Livewire::test(ImportExpenses::class)->assertForbidden();
        $this->assertDatabaseCount('expenses', 0);
    }

    /** Preview HTML must escape imported markup while retaining the complete original name as text. */
    public function test_preview_escapes_user_controlled_csv_text(): void
    {
        $this->upload('<script>alert(1)</script>')->call('mapReferences')->call('previewImport')
            ->assertHasNoErrors()->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
        $this->assertDatabaseCount('expenses', 0);
    }

    /** Another administrator must not reuse a source draft accepted in a different authenticated session. */
    public function test_another_administrator_cannot_apply_someone_elses_draft(): void
    {
        $page = $this->upload()->call('mapReferences')->call('previewImport');
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $page->callAction('applyImport')->assertHasErrors(['file']);
        $this->assertDatabaseCount('expenses', 0);
    }

    /** Revoked administrator privileges must prevent a previously prepared import from being applied. */
    public function test_privileges_are_rechecked_when_applying_a_preview(): void
    {
        $page = $this->upload()->call('mapReferences')->call('previewImport');
        $actor = auth()->user();
        $actor->update(['is_admin' => false]);
        $this->actingAs($actor);
        $page->callAction('applyImport')->assertForbidden();
        $this->assertDatabaseCount('expenses', 0);
    }

    /** A stale-data failure must close its modal, expose the error and permit a newly reviewed retry. */
    public function test_stale_preview_can_be_reviewed_and_retried_without_a_stuck_modal(): void
    {
        $page = $this->upload()->call('mapReferences')->call('previewImport');
        $storage = FileUploadConfiguration::storage();
        $path = FileUploadConfiguration::path($page->get('file')->getFilename(), false);
        $person = Participant::sole();
        Expense::create(['name' => 'Concurrent cost', 'payer_id' => $person->id, 'amount_cents' => 100, 'interval_months' => 1, 'start_month' => '2027-01', 'split_mode' => 'personal', 'shares' => [['participant_id' => $person->id]]]);
        $page->callAction('applyImport')->assertHasErrors(['preview'])->assertSet('mountedActions', []);
        $this->assertDatabaseCount('expenses', 1);
        $storage->assertExists([$path, $path.'.json']);
        $page->call('previewImport')->assertHasNoErrors()->callAction('applyImport')
            ->assertHasNoErrors()->assertRedirect(ExpenseResource::getUrl());
        $this->assertDatabaseCount('expenses', 2);
        $storage->assertMissing([$path, $path.'.json']);
    }

    /** The session must contain only an owned temporary-file reference, keeping CSV bodies out of cookie sessions. */
    public function test_session_keeps_only_small_source_metadata(): void
    {
        $page = $this->upload();
        $draft = session()->get('expense-csv-import.'.auth()->id().'.'.$page->get('token'));
        $this->assertSame(['file', 'delimiter'], array_keys($draft));
        $this->assertLessThan(1024, strlen(json_encode($draft)));
        $this->assertArrayNotHasKey('csv', $draft);
        $page->call('mapReferences')->call('previewImport')->assertHasNoErrors();
    }

    /** Removed temporary uploads must report expiry without applying the formerly accepted preview. */
    public function test_removed_temporary_source_cannot_be_applied(): void
    {
        $page = $this->upload()->call('mapReferences')->call('previewImport');
        $page->get('file')->delete();
        $page->callAction('applyImport')->assertHasErrors(['file']);
        $this->assertDatabaseCount('expenses', 0);
    }

    /** A stale server draft must report a useful error rather than applying a remembered browser preview. */
    public function test_expired_upload_draft_cannot_be_applied(): void
    {
        $page = $this->upload()->call('mapReferences')->call('previewImport');
        session()->forget('expense-csv-import.'.auth()->id().'.'.$page->get('token'));

        $page->callAction('applyImport')->assertHasErrors(['file']);

        $this->assertDatabaseCount('expenses', 0);
    }
}
