<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\LoadDemoHousehold;
use App\Support\ClosingSchedulePreview;
use App\Support\MonthlyClosingSchedule;
use App\Support\Settings;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * System settings page: household-wide switches such as Gravatar avatars.
 */
class SystemSettings extends Page implements HasSchemas
{
    use InteractsWithSchemas;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?int $navigationSort = 8;

    protected string $view = 'filament.pages.system-settings';

    /** Form state, keyed by field name. */
    public ?array $data = [];

    /** Read-only example month for the timeline; never persisted with household settings. */
    public string $closingPreviewMonth = '';

    /**
     * Offer an administrator-only household replacement with a validated, explicit confirmation.
     *
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('loadDemoData')->label(__('demo.action'))->icon(Heroicon::OutlinedBeaker)->color('danger')
                ->visible(fn (): bool => Auth::user()?->is_admin === true)
                ->requiresConfirmation()->modalHeading(__('demo.confirm_heading'))
                ->modalDescription(__('demo.confirm_description'))->modalSubmitActionLabel(__('demo.confirm_submit'))
                ->schema([
                    TextInput::make('month')->label(__('demo.month'))->type('month')->default(now()->format('Y-m'))
                        ->required()->rules(['date_format:Y-m', 'after_or_equal:2001-01', 'before_or_equal:2099-12']),
                    TextInput::make('confirmation')->label(__('demo.confirmation'))->helperText(__('demo.confirmation_hint'))
                        ->required()->rules([Rule::in(['DEMO'])])->autocomplete(false),
                ])
                ->action(function (array $data): void {
                    $administrator = Auth::user();
                    abort_unless($administrator instanceof User && $administrator->is_admin === true, 403);
                    app(LoadDemoHousehold::class)->replace($administrator, $data['month']);
                    Notification::make()->success()->title(__('demo.loaded'))->send();
                    $this->redirect(Settlement::getUrl(['month' => $data['month']]));
                }),
        ];
    }

    /**
     * Page title (translated).
     */
    public function getTitle(): string
    {
        return __('settings.title');
    }

    /**
     * Navigation label (translated).
     */
    public static function getNavigationLabel(): string
    {
        return __('settings.title');
    }

    /**
     * Sidebar group (translated).
     */
    public static function getNavigationGroup(): string
    {
        return __('nav.groups.system');
    }

    /**
     * Fill the form with the persisted settings.
     */
    public function mount(): void
    {
        $automatic = Settings::automaticClosing();
        $automatic['user_id'] = $automatic['user_id'] ?: (string) Auth::id();
        $reference = $automatic['enabled'] ? $automatic : Settings::closingReminder();
        $this->closingPreviewMonth = MonthlyClosingSchedule::dueMonth($reference, CarbonImmutable::now(config('app.timezone'))->endOfMonth())
            ?? CarbonImmutable::now(config('app.timezone'))->format('Y-m');
        $this->form->fill([
            'dashboard_open_month' => Settings::preferOpenSettlementMonth(),
            'gravatar_enabled' => Settings::gravatarEnabled(),
            'gravatar_style' => Settings::gravatarStyle(),
            'mail_body' => Settings::mailBody(),
            ...collect(Settings::closingReminder())->mapWithKeys(fn (mixed $value, string $key): array => ['closing_reminder_'.$key => $value])->all(),
            ...collect($automatic)->mapWithKeys(fn (mixed $value, string $key): array => ['automatic_closing_'.$key => $value])->all(),
        ]);
    }

    /**
     * Define the settings form.
     */
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make(__('settings.title'))
                ->extraAttributes(['class' => 'sn-settings-tabs'])
                ->columnSpanFull()
                ->tabs([
                    Tab::make(__('settings.dashboard'))
                        ->icon(Heroicon::OutlinedHome)
                        ->schema([
                            Section::make(__('settings.dashboard'))
                                ->contained(false)
                                ->schema([
                                    Toggle::make('dashboard_open_month')->label(__('settings.dashboard_open_month'))
                                        ->helperText(__('settings.dashboard_open_month_hint')),
                                ]),
                        ]),
                    Tab::make(__('settings.avatars'))
                        ->icon(Heroicon::OutlinedUserCircle)
                        ->schema([
                            Section::make(__('settings.avatars'))
                                ->contained(false)
                                ->description(__('settings.avatars_desc'))
                                ->schema([
                                    Toggle::make('gravatar_enabled')->label(__('settings.gravatar'))->live()
                                        ->helperText(__('settings.gravatar_hint')),
                                    Select::make('gravatar_style')->label(__('settings.gravatar_style'))
                                        ->options(__('settings.gravatar_styles'))->required()
                                        ->visible(fn (Get $get): bool => (bool) $get('gravatar_enabled'))
                                        ->helperText(__('settings.gravatar_style_hint')),
                                ]),
                        ]),
                    Tab::make(__('settings.closing_reminders'))
                        ->icon(Heroicon::OutlinedBell)
                        ->schema([
                            Section::make(__('settings.closing_reminders'))
                                ->contained(false)
                                ->description(__('settings.closing_reminder_hint', ['timezone' => config('app.timezone')]))
                                ->schema([
                                    Toggle::make('closing_reminder_enabled')
                                        ->label(__('settings.closing_reminder_enabled'))->live(),
                                    Select::make('closing_reminder_target')
                                        ->label(__('settings.closing_reminder_target'))
                                        ->options(__('settings.closing_reminder_targets'))->required()->live()
                                        ->helperText(__('settings.closing_target_hint'))
                                        ->visible(fn (Get $get): bool => (bool) $get('closing_reminder_enabled')),
                                    Select::make('closing_reminder_day')
                                        ->label(__('settings.closing_reminder_day'))->live()
                                        ->options(array_combine(range(1, 31), range(1, 31)))->required()
                                        ->rules(['integer', 'between:1,31'])
                                        ->visible(fn (Get $get): bool => (bool) $get('closing_reminder_enabled')),
                                    TextInput::make('closing_reminder_time')->type('time')->live(onBlur: true)
                                        ->label(__('settings.closing_reminder_time'))
                                        ->required()->rules(['date_format:H:i'])
                                        ->visible(fn (Get $get): bool => (bool) $get('closing_reminder_enabled')),
                                ]),
                            View::make('filament.closing-schedule-timeline')->viewData(['previewId' => 'reminder']),
                        ]),
                    Tab::make(__('settings.automatic_closing'))
                        ->icon(Heroicon::OutlinedClock)
                        ->schema([
                            Section::make(__('settings.automatic_closing'))
                                ->contained(false)
                                ->description(__('settings.automatic_closing_hint', ['timezone' => config('app.timezone')]))
                                ->schema([
                                    Toggle::make('automatic_closing_enabled')->label(__('settings.automatic_closing_enabled'))->live(),
                                    Select::make('automatic_closing_target')->label(__('settings.automatic_closing_target'))
                                        ->options(__('settings.automatic_closing_targets'))->required()->live()
                                        ->helperText(__('settings.closing_target_hint'))
                                        ->visible(fn (Get $get): bool => (bool) $get('automatic_closing_enabled')),
                                    Select::make('automatic_closing_day')->label(__('settings.automatic_closing_day'))->live()
                                        ->options(array_combine(range(1, 31), range(1, 31)))->required()->rules(['integer', 'between:1,31'])
                                        ->visible(fn (Get $get): bool => (bool) $get('automatic_closing_enabled')),
                                    TextInput::make('automatic_closing_time')->type('time')->live(onBlur: true)->label(__('settings.automatic_closing_time'))
                                        ->required()->rules(['date_format:H:i'])->helperText(__('settings.automatic_closing_order_hint'))
                                        ->visible(fn (Get $get): bool => (bool) $get('automatic_closing_enabled')),
                                    Select::make('automatic_closing_user_id')->label(__('settings.automatic_closing_user'))
                                        ->options(fn (): array => User::where('is_admin', true)->orderBy('name')->get()
                                            ->mapWithKeys(fn (User $user): array => [$user->id => $user->name.' ('.$user->email.')'])->all())
                                        ->required()->rules(['integer', Rule::exists('users', 'id')->where('is_admin', true)])
                                        ->visible(fn (Get $get): bool => (bool) $get('automatic_closing_enabled')),
                                ]),
                            View::make('filament.closing-schedule-timeline')->viewData(['previewId' => 'closing']),
                        ]),
                    Tab::make(__('settings.closing_mail'))
                        ->icon(Heroicon::OutlinedEnvelope)
                        ->schema([
                            Section::make(__('settings.closing_mail'))
                                ->contained(false)
                                ->schema([
                                    Textarea::make('mail_body')->label(__('settings.mail_body'))->rows(10)->required()
                                        ->helperText(__('settings.mail_body_hint')),
                                ]),
                        ]),
                ]),
        ])->statePath('data');
    }

    /** Render unsaved form choices without running automation or writing settings.
     * @return array{month: string, validMonth: bool, invalid: bool, conflict: bool, months: list<array{label: string, width: float, target: bool}>, events: list<array{kind: string, datetime: string, label: string, position: float, clamped: bool}>}
     */
    public function closingSchedulePreview(): array
    {
        $schedules = [];
        foreach (['closing_reminder', 'automatic_closing'] as $prefix) {
            $schedules[] = [
                'enabled' => (bool) ($this->data[$prefix.'_enabled'] ?? false),
                'day' => $this->data[$prefix.'_day'] ?? '',
                'time' => $this->data[$prefix.'_time'] ?? '',
                'target' => $this->data[$prefix.'_target'] ?? '',
            ];
        }

        return ClosingSchedulePreview::make($this->closingPreviewMonth, ...$schedules);
    }

    /**
     * Persist the settings.
     */
    public function save(): void
    {
        abort_unless(Auth::user()?->is_admin === true, 403);
        $state = $this->form->getState();
        $reminder = Settings::closingReminder();
        $automatic = Settings::automaticClosing();
        foreach (array_keys($reminder) as $key) {
            $reminder[$key] = $state['closing_reminder_'.$key] ?? $reminder[$key];
        }
        foreach (array_keys($automatic) as $key) {
            $automatic[$key] = $state['automatic_closing_'.$key] ?? $automatic[$key];
        }
        if (! MonthlyClosingSchedule::hasReminderBeforeClosing($reminder, $automatic)) {
            throw ValidationException::withMessages([
                'data.automatic_closing_time' => __('settings.automatic_closing_order_error'),
                'data.closing_reminder_time' => __('settings.automatic_closing_order_error'),
            ]);
        }
        DB::transaction(function () use ($state): void {
            Settings::set('dashboard_open_month', ($state['dashboard_open_month'] ?? true) ? '1' : '0');
            Settings::set('gravatar_enabled', ($state['gravatar_enabled'] ?? false) ? '1' : '0');
            Settings::set('gravatar_style', $state['gravatar_style'] ?? Settings::gravatarStyle());
            Settings::set('mail_body', $state['mail_body'] ?? __('mail.default_body'));
            $previous = Settings::closingReminder();
            Settings::set('closing_reminder_enabled', ($state['closing_reminder_enabled'] ?? false) ? '1' : '0');
            foreach (['day', 'time', 'target'] as $key) {
                Settings::set('closing_reminder_'.$key, (string) ($state['closing_reminder_'.$key] ?? $previous[$key]));
            }
            $previousAutomatic = Settings::automaticClosing();
            Settings::set('automatic_closing_enabled', ($state['automatic_closing_enabled'] ?? false) ? '1' : '0');
            foreach (['day', 'time', 'target', 'user_id'] as $key) {
                Settings::set('automatic_closing_'.$key, (string) ($state['automatic_closing_'.$key] ?? $previousAutomatic[$key]));
            }
            if (Settings::automaticClosing() !== $previousAutomatic) {
                DB::table('automatic_closing_attempts')->delete();
            }
            if (Settings::closingReminder() !== $previous) {
                DB::table('closing_reminder_deliveries')->whereNull('sent_at')->delete();
            }
        });
        Notification::make()->success()->title(__('settings.saved'))->send();
    }
}
