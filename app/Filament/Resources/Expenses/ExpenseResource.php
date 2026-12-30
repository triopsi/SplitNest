<?php

namespace App\Filament\Resources\Expenses;

use App\Filament\Resources\Expenses\Pages\ImportExpenses;
use App\Filament\Resources\Expenses\Pages\ManageExpenses;
use App\Filament\Support\ScheduleFields;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\Income;
use App\Models\Participant;
use App\Support\Money;
use App\Support\Month;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Filament resource for managing household expenses and their allocation.
 */
class ExpenseResource extends Resource
{
    protected static ?string $model = Expense::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 5;

    /**
     * Singular model label (translated).
     */
    public static function getModelLabel(): string
    {
        return __('expenses.label');
    }

    /**
     * Plural model label (translated).
     */
    public static function getPluralModelLabel(): string
    {
        return __('expenses.plural');
    }

    /**
     * Sidebar group (translated).
     */
    public static function getNavigationGroup(): string
    {
        return __('nav.groups.household');
    }

    /**
     * Define the create/edit form for an expense.
     */
    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('expenses.sections.what'))
                    ->description(__('expenses.sections.what_desc'))
                    ->schema([
                        TextInput::make('name')->label(__('expenses.fields.name'))->placeholder(__('expenses.fields.name_placeholder'))->required()->maxLength(255)
                            ->helperText(__('expenses.fields.name_hint')),
                        Select::make('payer_id')->label(__('expenses.fields.payer'))
                            ->options(fn (Get $get): array => ['joint' => __('expenses.joint_account.name')] + Participant::where(fn (Builder $query): Builder => $query->whereNull('archived_from_month')->orWhere('id', is_numeric($get('payer_id')) ? $get('payer_id') : null))->orderBy('name')->pluck('name', 'id')->all())
                            ->afterStateHydrated(function (Set $set, ?Expense $record): void {
                                if ($record && $record->payer_id === null) {
                                    $set('payer_id', 'joint');
                                }
                            })
                            ->dehydrateStateUsing(fn (mixed $state): ?int => $state === 'joint' ? null : (int) $state)
                            ->searchable()->required()->live()
                            ->afterStateUpdated(function (Set $set, Get $get, mixed $state): void {
                                if ($state === 'joint') {
                                    $set('savings_budget_id', null);
                                }
                                if ($get('split_mode') === 'personal' && $state !== 'joint') {
                                    $set('shares', [['participant_id' => $state, 'percentage' => null]]);
                                }
                            })
                            ->helperText(__('expenses.joint_account.payer_help')),
                        Select::make('savings_budget_id')->label(__('funding.savings_destination'))
                            ->relationship('savingsBudget', 'name')->preload()->searchable()->live()
                            ->disabled(fn (Get $get): bool => $get('payer_id') === 'joint')->saved()
                            ->placeholder(__('funding.normal_expense'))
                            ->helperText(__('funding.savings_help'))
                            ->afterStateUpdated(function (Set $set, mixed $state): void {
                                if ($state) {
                                    $set('budget_id', null);
                                }
                            })
                            ->createOptionForm([TextInput::make('name')->label(__('funding.name'))->required()->maxLength(255)]),
                        Select::make('budget_id')->label(__('funding.budget'))->relationship('budget', 'name')->preload()->searchable()
                            ->disabled(fn (Get $get): bool => (bool) $get('savings_budget_id'))->saved()
                            ->helperText(__('funding.budget_expense_help'))
                            ->createOptionForm([TextInput::make('name')->label(__('funding.name'))->required()->maxLength(255)]),
                    ]),
                Section::make(__('expenses.sections.schedule'))
                    ->description(__('expenses.sections.schedule_desc'))
                    ->schema([
                        ...ScheduleFields::make(withMonthlyDistribution: true),
                        Repeater::make('price_changes')->label(__('expenses.prices.title'))->defaultItems(0)->reorderable(false)
                            ->addActionLabel(__('expenses.prices.add'))->helperText(__('expenses.prices.help'))
                            ->schema([
                                TextInput::make('month')->label(__('expenses.prices.from'))->type('month')->required()->rules(['date_format:Y-m'])->distinct(),
                                TextInput::make('amount')->label(__('schedule.amount'))->suffix('€')->required()->rules(['regex:/^\d{1,7}([.,]\d{1,2})?$/D']),
                            ])->columns(2),
                    ]),
                Section::make(__('expenses.sections.split'))
                    ->description(__('expenses.sections.split_desc'))
                    ->schema([
                        Select::make('split_mode')->label(__('expenses.fields.split_mode'))->options(Expense::modeLabels())->default('percentage')->required()->live()
                            ->afterStateUpdated(function (Set $set, Get $get, mixed $state): void {
                                if ($state === 'personal') {
                                    $participantId = $get('payer_id') === 'joint'
                                        ? (collect($get('shares') ?? [])->first()['participant_id'] ?? null)
                                        : $get('payer_id');
                                    $set('shares', [['participant_id' => $participantId, 'percentage' => null]]);
                                } elseif ($state === 'percentage') {
                                    $set('shares', collect($get('shares') ?? [])->map(fn (array $share): array => [...$share, 'percentage' => $share['percentage'] ?? '50'])->all());
                                }
                            })
                            ->helperText(__('expenses.fields.split_hint')),
                        Repeater::make('shares')->label(__('expenses.fields.shares'))->minItems(1)->required()->reorderable(false)
                            ->addActionLabel(__('expenses.fields.add_person'))
                            ->helperText(fn (Get $get): string => match ($get('split_mode')) {
                                'percentage' => __('expenses.share_hints.percentage'),
                                'income' => __('expenses.share_hints.income'),
                                'equal' => __('expenses.share_hints.equal'),
                                'personal' => __('expenses.share_hints.personal'),
                                default => __('expenses.share_hints.default'),
                            })
                            ->addable(fn (Get $get): bool => $get('split_mode') !== 'personal')
                            ->deletable(fn (Get $get): bool => $get('split_mode') !== 'personal')
                            ->maxItems(fn (Get $get) => $get('split_mode') === 'personal' ? 1 : 100)
                            ->default(fn () => Participant::whereNull('archived_from_month')->orderBy('id')->limit(2)->get()->map(fn ($p) => ['participant_id' => $p->id, 'percentage' => '50'])->all())
                            ->schema([
                                Select::make('participant_id')->label(__('expenses.fields.participant'))->options(fn (Get $get) => Participant::where(fn (Builder $query): Builder => $query->whereNull('archived_from_month')->orWhereKey($get('participant_id')))->orderBy('name')->pluck('name', 'id'))
                                    ->searchable()->required()->distinct()->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                                TextInput::make('percentage')->label(__('expenses.fields.percentage'))->suffix('%')->default('50')
                                    ->visible(fn (Get $get) => $get('../../split_mode') === 'percentage')
                                    ->required(fn (Get $get) => $get('../../split_mode') === 'percentage')
                                    ->rules(['regex:/^\d{1,3}([.,]\d{1,2})?$/D'])->helperText(__('expenses.fields.percentage_hint')),
                            ])
                            ->rules([fn (Get $get) => function (string $attribute, mixed $value, \Closure $fail) use ($get) {
                                if ($get('split_mode') === 'percentage') {
                                    try {
                                        $sum = array_sum(array_map(fn ($share) => Money::cents($share['percentage'] ?? '', 'shares'), $value));
                                        if ($sum !== 10000) {
                                            $fail(__('expenses.validation.sum_100'));
                                        }
                                    } catch (ValidationException) {
                                        $fail(__('expenses.fields.percentage_hint'));
                                    }
                                }
                            }]),
                    ]),
                Textarea::make('notes')->label(__('expenses.fields.notes'))->columnSpanFull()
                    ->helperText(__('expenses.fields.notes_hint')),
            ]);
    }

    /**
     * Define the expenses table (columns and record actions).
     */
    public static function table(Table $table): Table
    {
        return $table->paginationPageOptions([10, 25, 50, 100])->defaultPaginationPageOption(100)->columns([
            TextColumn::make('name')->label(__('expenses.table.name'))->searchable()->sortable()->toggleable(),
            TextColumn::make('payer.name')->label(__('expenses.table.payer'))->sortable()->html()->toggleable()
                ->state(fn (Expense $record): string => $record->payer?->name ?? __('expenses.joint_account.name'))
                ->formatStateUsing(fn (Expense $record): string => view('components.person', ['name' => $record->payer?->name ?? __('expenses.joint_account.name'), 'email' => $record->payer?->email])->render()),
            TextColumn::make('amount_cents')->label(__('expenses.table.amount'))->formatStateUsing(fn ($state) => Money::format($state))->sortable()->toggleable()
                ->description(function (Expense $record): ?string {
                    $next = $record->nextBillingMonth(now()->format('Y-m'));

                    return $record->price_changes && $next !== null ? __('expenses.prices.next', ['amount' => Money::format($record->amountForMonth($next))]) : null;
                }),
            TextColumn::make('monthly_distribution')->label(__('schedule.accounting'))->badge()->toggleable()
                ->formatStateUsing(fn (bool $state): string => __($state ? 'schedule.monthly_distribution' : 'schedule.on_due_date')),
            TextColumn::make('savingsBudget.name')->label(__('funding.savings_destination'))->placeholder(__('funding.normal_expense'))->toggleable(),
            TextColumn::make('budget.name')->label(__('funding.budget'))->placeholder('–')->toggleable(),
            TextColumn::make('next_billing')->label(__('expenses.table.next_billing'))->toggleable()
                ->getStateUsing(fn (Expense $record): string => ($next = $record->nextBillingMonth(now()->format('Y-m')))
                    ? Month::format($next) : '–'),
            TextColumn::make('split_mode')->label(__('expenses.table.split_mode'))->formatStateUsing(fn ($state) => Expense::modeLabels()[$state])->badge()->toggleable(),
            TextColumn::make('start_month')->formatStateUsing(fn (string $state): string => Month::format($state))->label(__('expenses.table.from'))->sortable()->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('end_month')->formatStateUsing(fn (string $state): string => Month::format($state))->label(__('expenses.table.until'))->placeholder(__('schedule.unlimited'))->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('interval_months')->label(__('incomes.table.interval'))->formatStateUsing(fn ($state) => $state ? __('schedule.every_x_months', ['count' => $state]) : __('schedule.one_off'))->toggleable(),
        ])->filters([
            SelectFilter::make('payer')->relationship('payer', 'name')->label(__('expenses.filters.payer')),
            SelectFilter::make('joint_account')->label(__('expenses.joint_account.name'))->options(['joint' => __('expenses.joint_account.name')])
                ->query(fn (Builder $query, array $data): Builder => ($data['value'] ?? null) === 'joint' ? $query->whereNull('payer_id') : $query),
            SelectFilter::make('split_mode')->label(__('expenses.filters.split_mode'))->options(Expense::modeLabels()),
        ])->recordActions([EditAction::make(), DeleteAction::make()
            ->disabled(fn (Expense $record): bool => Income::where('expense_id', $record->id)->exists())
            ->tooltip(fn (Expense $record): ?string => Income::where('expense_id', $record->id)->exists() ? __('funding.remove_refunds_first') : null),
        ])->groups([
            Group::make('interval_months')
                ->collapsible()
                ->label(__('incomes.table.interval'))
                ->getTitleFromRecordUsing(fn (Expense $record): string => $record->interval_months ? __('schedule.every_x_months', ['count' => $record->interval_months]) : __('schedule.one_off')),
            Group::make('split_mode')
                ->collapsible()
                ->label(__('expenses.table.split_mode'))
                ->getTitleFromRecordUsing(fn (Expense $record): string => Expense::modeLabels()[$record->split_mode]),
            Group::make('payer.name')
                ->collapsible()
                ->label(__('expenses.table.payer'))
                ->getTitleFromRecordUsing(fn (Expense $record): string => $record->payer?->name ?? __('expenses.joint_account.name')),
            Group::make('budget_pool')
                ->collapsible()
                ->label(__('funding.budget'))
                ->getKeyFromRecordUsing(fn (Expense $record): string => (string) ($record->budget_id ?? $record->savings_budget_id ?? 'none'))
                ->getTitleFromRecordUsing(fn (Expense $record): string => $record->budget?->name ?? $record->savingsBudget?->name ?? __('expenses.without_budget'))
                ->orderQueryUsing(fn (Builder $query, string $direction): Builder => $query
                    ->with(['budget', 'savingsBudget'])
                    ->orderByRaw('CASE WHEN COALESCE(expenses.budget_id, expenses.savings_budget_id) IS NULL THEN 1 ELSE 0 END')
                    ->orderBy(Budget::query()->select('name')->whereRaw('budgets.id = COALESCE(expenses.budget_id, expenses.savings_budget_id)'), $direction)
                    ->orderBy(DB::raw('COALESCE(expenses.budget_id, expenses.savings_budget_id)'), $direction))
                ->groupQueryUsing(fn (QueryBuilder $query): QueryBuilder => $query->groupByRaw('COALESCE(budget_id, savings_budget_id)'))
                ->scopeQueryByKeyUsing(fn (Builder $query, ?string $key): Builder => in_array($key, [null, 'none'], true)
                    ? $query->whereNull('expenses.budget_id')->whereNull('expenses.savings_budget_id')
                    : $query->where(fn (Builder $query): Builder => $query
                        ->where('expenses.budget_id', $key)
                        ->orWhere(fn (Builder $query): Builder => $query->whereNull('expenses.budget_id')->where('expenses.savings_budget_id', $key)))),
        ])->defaultGroup('interval_months');
    }

    /**
     * Register the resource pages (single manage page).
     *
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return ['index' => ManageExpenses::route('/'), 'import' => ImportExpenses::route('/import')];
    }
}
