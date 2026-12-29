<?php

namespace App\Filament\Resources\Expenses\Pages;

use App\Filament\Resources\Expenses\ExpenseResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;

/**
 * Single-page CRUD screen for expenses.
 */
class ManageExpenses extends ManageRecords
{
    protected static string $resource = ExpenseResource::class;

    /** Explain expense fields and allocation before the list, with optional detailed budget guidance. */
    #[Unexposed]
    public function content(Schema $schema): Schema
    {
        $schema = parent::content($schema);

        return $schema->components([
            View::make('filament.expenses-help'),
            View::make('filament.budget-help')->viewData(['collapsed' => true]),
            ...$schema->getComponents(),
        ]);
    }

    /**
     * Create expenses or download all filtered table records as CSV.
     *
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
            Action::make('importCsv')->label(__('csv-import.title'))
                ->icon('heroicon-o-arrow-up-tray')->color('gray')
                ->url(ExpenseResource::getUrl('import')),
            Action::make('exportCsv')->label(__('expenses.export.label'))
                ->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->tooltip(__('expenses.export.help'))
                ->url(fn (): string => $this->csvExportUrl()),
        ];
    }

    /** Link to a native download using the applied filters, not any unsubmitted filter edits. */
    protected function csvExportUrl(): string
    {
        $group = $this->getTableGrouping();
        $sortColumn = $this->getTableSortColumn();
        $sort = $sortColumn && isset($this->getTable()->getVisibleColumns()[$sortColumn]) ? $this->tableSort : null;

        return route('expenses.export.csv', [
            'search' => $this->getTableSearch(), 'filters' => $this->tableFilters,
            'sort' => $sort,
            'grouping' => $group ? $group->getId().':'.($this->getTableGroupingDirection() ?? $this->getTable()->getDefaultGroupDirection()) : 'none',
        ]);
    }
}
