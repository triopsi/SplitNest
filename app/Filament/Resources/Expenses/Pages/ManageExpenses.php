<?php

namespace App\Filament\Resources\Expenses\Pages;

use App\Filament\Resources\Expenses\ExpenseResource;
use App\Services\ExpenseCsvExport;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
            Action::make('exportCsv')->label(__('expenses.export.label'))
                ->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->tooltip(__('expenses.export.help'))
                ->action(function (): StreamedResponse {
                    abort_unless(Auth::user()?->is_admin === true, 403);

                    return app(ExpenseCsvExport::class)->download($this->getTableQueryForExport());
                }),
        ];
    }
}
