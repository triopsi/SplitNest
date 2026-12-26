<?php

namespace App\Http\Controllers;

use App\Filament\Resources\Expenses\Pages\ManageExpenses;
use App\Http\Requests\ExpenseCsvExportRequest;
use App\Services\ExpenseCsvExport;
use Filament\Facades\Filament;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Download CSV directly over HTTP so Livewire cannot buffer or base64-encode the full file. */
class ExpenseCsvExportController extends Controller
{
    /** Rebuild the validated table context and reuse Filament's displayed, unpaginated query. */
    public function __invoke(ExpenseCsvExportRequest $request, ExpenseCsvExport $export): StreamedResponse
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $state = $request->validated();
        /** @var ManageExpenses $page */
        $page = app('livewire')->new(ManageExpenses::class);
        $page->tableSearch = $state['search'] ?? '';
        $page->tableFilters = $state['filters'] ?? [];
        $page->tableSort = $state['sort'] ?? null;
        $grouping = $state['grouping'] ?? 'interval_months:asc';
        $page->tableGrouping = $grouping === 'none' ? null : $grouping;
        $page->bootedInteractsWithTable();
        if ($state['sort'] ?? null) {
            $page->getTable()->getColumn(explode(':', $state['sort'])[0])?->toggleable(false);
        }

        return $export->download($page->getFilteredSortedTableQuery());
    }
}
