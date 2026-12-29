<?php

namespace App\Filament\Resources\Expenses\Pages;

use App\Filament\Resources\Expenses\ExpenseResource;
use App\Models\Budget;
use App\Models\Participant;
use App\Models\User;
use App\Services\ExpenseCsvImport;
use App\Services\ExpenseCsvReader;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use RuntimeException;
use Throwable;

/** Guide administrators through upload, column/reference mapping and an explicitly confirmed CSV preview. */
class ImportExpenses extends Page
{
    use WithFileUploads;

    protected static string $resource = ExpenseResource::class;

    protected string $view = 'filament.expense-csv-import';

    /** @var TemporaryUploadedFile|null */
    public $file;

    public string $delimiter = ';';

    public string $mode = 'new';

    /** @var array<string, string> */
    public array $columns = [];

    /** @var array<string, string> */
    public array $references = [];

    #[Locked]
    public string $token;

    /** @var list<string> */
    #[Locked]
    public array $headers = [];

    /** @var array<string, array{kind: string, label: string, suggested: string}> */
    #[Locked]
    public array $referenceLabels = [];

    #[Locked]
    public bool $referencesMapped = false;

    /** @var array<string, mixed>|null */
    #[Locked]
    public ?array $preview = null;

    /** Start a private import draft without storing financial rows in browser-controlled properties. */
    public function mount(): void
    {
        $this->administrator();
        $this->token = (string) Str::uuid();
    }

    /** Name the focused import page within the Costs resource. */
    public function getTitle(): string
    {
        return __('csv-import.title');
    }

    /** Validate and parse the temporary upload; merely opening or reading a file never changes costs. */
    public function readFile(): void
    {
        $this->administrator();
        $this->validate(['file' => ['required', 'file', 'max:1024', 'extensions:csv,txt'], 'delimiter' => ['required', Rule::in([';', ','])]]);
        $csv = $this->file->get();
        $document = app(ExpenseCsvReader::class)->read($csv, $this->delimiter);
        session()->put($this->sessionKey(), ['file' => $this->file->getFilename(), 'delimiter' => $this->delimiter]);
        $this->headers = $document['headers'];
        $this->columns = app(ExpenseCsvImport::class)->columns($this->headers);
        $this->referenceLabels = $this->references = [];
        $this->referencesMapped = false;
        $this->preview = null;
        $this->resetErrorBag();
    }

    /** Show every referenced local destination, preselecting only unambiguous exact-name matches. */
    public function mapReferences(): void
    {
        $draft = $this->draft();
        $document = app(ExpenseCsvReader::class)->read($draft['csv'], $draft['delimiter']);
        $this->referenceLabels = app(ExpenseCsvImport::class)->references($document, $this->columns);
        $this->references = array_map(fn (array $reference): string => $reference['suggested'], $this->referenceLabels);
        $this->referencesMapped = true;
        $this->preview = null;
        $this->resetErrorBag();
    }

    /** Render row-level errors and complete destructive impact before offering the apply action. */
    public function previewImport(): void
    {
        $draft = $this->draft();
        $this->preview = app(ExpenseCsvImport::class)->preview($this->administrator(), $draft['csv'], $this->columns, $this->references, $this->mode, $draft['delimiter']);
        session()->put($this->sessionKey().'.digest', $this->preview['digest']);
        $this->resetErrorBag();
    }

    /** Invalidate visible confirmation whenever an administrator changes any preview input. */
    public function updated(string $property): void
    {
        if (in_array(explode('.', $property)[0], ['columns', 'references', 'mode', 'file', 'delimiter'], true)) {
            $this->preview = null;
            session()->forget($this->sessionKey().'.digest');
            if (str_starts_with($property, 'columns')) {
                $this->referenceLabels = $this->references = [];
                $this->referencesMapped = false;
            }
            if (in_array($property, ['file', 'delimiter'], true)) {
                $this->headers = $this->referenceLabels = $this->references = [];
                $this->referencesMapped = false;
                session()->forget($this->sessionKey());
            }
        }
    }

    /** Require the accepted server-side draft and current permissions even for forged Livewire action calls. */
    public function applyImportAction(): Action
    {
        return Action::make('applyImport')->label(__('csv-import.apply'))->icon('heroicon-o-arrow-up-tray')
            ->color($this->mode === 'replace' ? 'danger' : 'primary')
            ->requiresConfirmation()->modalHeading(__('csv-import.confirm_heading'))
            ->modalDescription(__('csv-import.confirm_description'))
            ->schema([
                Checkbox::make('confirmed')->label(__('csv-import.confirm_replace'))
                    ->visible(fn (): bool => $this->mode === 'replace')->accepted()->required(),
            ])
            ->action(function (array $data): void {
                $actor = $this->administrator();
                try {
                    $draft = $this->draft();
                    if (! $this->preview || empty($draft['digest'])) {
                        throw ValidationException::withMessages(['preview' => __('csv-import.preview_required')]);
                    }
                    app(ExpenseCsvImport::class)->apply($actor, $draft['csv'], $this->columns, $this->references, $this->mode, $draft['digest'], (bool) ($data['confirmed'] ?? false), $draft['delimiter']);
                } catch (ValidationException $exception) {
                    $this->preview = null;
                    $this->unmountAction();
                    throw $exception;
                } catch (Throwable $exception) {
                    report($exception);
                    $this->preview = null;
                    $this->unmountAction();
                    throw ValidationException::withMessages(['preview' => __('csv-import.failed')]);
                }
                $this->discardDraft();
                Notification::make()->success()->title(__('csv-import.success'))->send();
                $this->redirect(ExpenseResource::getUrl());
            });
    }

    /** Discard the private draft without applying any change. */
    public function cancelImport(): void
    {
        $this->administrator();
        $this->discardDraft();
        $this->redirect(ExpenseResource::getUrl());
    }

    /** Remove only the authenticated page's accepted source and its upload metadata, without undoing a committed import. */
    protected function discardDraft(): void
    {
        $draft = session()->pull($this->sessionKey());
        $this->file = null;
        $filename = is_array($draft) ? ($draft['file'] ?? null) : null;

        if (! is_string($filename) || $filename === '' || basename($filename) !== $filename) {
            return;
        }

        try {
            $path = FileUploadConfiguration::path($filename, false);

            if (! FileUploadConfiguration::storage()->delete([$path, $path.'.json'])) {
                report(new RuntimeException('Unable to delete the temporary expense CSV draft.'));
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /** Supply local choices and canonical import fields without exposing arbitrary database queries.
     * @return array{fields: list<string>, required: list<string>, participants: array<int, string>, budgets: array<int, string>}
     */
    protected function getViewData(): array
    {
        $this->administrator();

        return [
            'fields' => ExpenseCsvImport::FIELDS, 'required' => ExpenseCsvImport::REQUIRED,
            'participants' => Participant::orderBy('name')->get()->mapWithKeys(fn (Participant $participant): array => [$participant->id => $participant->name.' (#'.$participant->id.')'])->all(),
            'budgets' => Budget::orderBy('name')->get()->mapWithKeys(fn (Budget $budget): array => [$budget->id => $budget->name.' (#'.$budget->id.')'])->all(),
        ];
    }

    /** Scope stored CSV contents to both the authenticated administrator and this particular page instance. */
    protected function sessionKey(): string
    {
        return 'expense-csv-import.'.Auth::id().'.'.$this->token;
    }

    /** Read only this page's server-side source, rejecting expired or missing drafts.
     * @return array{csv: string, delimiter: string, digest?: string}
     */
    protected function draft(): array
    {
        $this->administrator();
        $draft = session()->get($this->sessionKey());
        if (! is_array($draft) || ! isset($draft['file'], $draft['delimiter'])) {
            throw ValidationException::withMessages(['file' => __('csv-import.expired')]);
        }
        $file = TemporaryUploadedFile::createFromLivewire($draft['file']);
        if (! $file->exists()) {
            throw ValidationException::withMessages(['file' => __('csv-import.expired')]);
        }

        return ['csv' => $file->get(), 'delimiter' => $draft['delimiter'], ...isset($draft['digest']) ? ['digest' => $draft['digest']] : []];
    }

    /** Enforce administrator access on every mutating action, including direct Livewire requests. */
    protected function administrator(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->is_admin, 403);

        return $user;
    }
}
