<x-filament-panels::page>
    <div class="hh-stack">
        <section class="hh-section">
            <div class="hh-section-head"><h2>{{ __('csv-import.upload') }}</h2></div>
            <div class="hh-note space-y-4" x-data="{ uploading: false }" x-on:livewire-upload-start="uploading = true" x-on:livewire-upload-finish="uploading = false" x-on:livewire-upload-error="uploading = false" x-on:livewire-upload-cancel="uploading = false">
                <p>{{ __('csv-import.format') }}</p>
                <form wire:submit="readFile" class="flex flex-wrap items-end gap-4">
                    <label class="grid gap-2">{{ __('csv-import.file') }}<input type="file" wire:model="file" accept=".csv,.txt,text/csv,text/plain" required class="max-w-full"></label>
                    <label class="grid gap-2">{{ __('csv-import.delimiter') }}<select wire:model="delimiter" class="hh-input"><option value=";">;</option><option value=",">,</option></select></label>
                    <x-filament::button type="submit" x-bind:disabled="uploading">{{ __('csv-import.read') }}</x-filament::button>
                </form>
                <p x-show="uploading" x-cloak role="status">{{ __('csv-import.uploading') }}</p>
                @error('file')<p role="alert" class="text-danger-600">{{ $message }}</p>@enderror
            </div>
        </section>
        @if($headers)
            <section class="hh-section">
                <div class="hh-section-head"><h2>{{ __('csv-import.columns') }}</h2></div>
                <div class="hh-note space-y-4">
                    <p>{{ __('csv-import.columns_help') }}</p>
                    <form wire:submit="mapReferences" class="hh-stack">
                        <div class="hh-cards">
                            @foreach($fields as $field)
                                <label class="grid min-w-0 gap-2 break-words">{{ __('expenses.export.columns.'.$field) }} {{ in_array($field, $required, true) ? '*' : '' }}
                                    <select class="hh-input w-full min-w-0" wire:model.live="columns.{{ $field }}"><option value="">{{ __('csv-import.unmapped') }}</option>@foreach($headers as $index => $header)<option value="{{ $index }}">{{ $index + 1 }} · {{ $header }}</option>@endforeach</select>
                                    @error('columns.'.$field)<span role="alert" class="text-danger-600">{{ $message }}</span>@enderror
                                </label>
                            @endforeach
                        </div>
                        @error('columns')<p role="alert" class="text-danger-600">{{ $message }}</p>@enderror
                        <x-filament::button type="submit">{{ __('csv-import.map') }}</x-filament::button>
                    </form>
                </div>
            </section>
            @if($referencesMapped)
                <section class="hh-section">
                    <div class="hh-section-head"><h2>{{ __('csv-import.references') }}</h2></div>
                    <div class="hh-note space-y-4">
                        <p>{{ __('csv-import.references_help') }}</p>
                        <div class="hh-cards">
                            @foreach($referenceLabels as $key => $reference)
                                <label class="grid min-w-0 gap-2 break-words">{{ __('csv-import.kinds.'.$reference['kind']) }} · {{ $reference['label'] }}
                                    <select class="hh-input w-full min-w-0" wire:model.live="references.{{ $key }}"><option value="">{{ __('csv-import.choose') }}</option>
                                        @if($reference['kind'] === 'payer')<option value="joint">{{ __('expenses.joint_account.name') }}</option>@endif
                                        @foreach($reference['kind'] === 'budget' ? $budgets : $participants as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                                    </select>
                                </label>
                            @endforeach
                        </div>
                        <fieldset class="grid gap-3"><legend>{{ __('csv-import.mode') }}</legend>
                            @foreach(['new', 'all', 'replace'] as $modeOption)
                                <label class="flex items-start gap-3"><input type="radio" wire:model.live="mode" value="{{ $modeOption }}"><span><strong>{{ __('csv-import.modes.'.$modeOption) }}</strong><br>{{ __('csv-import.mode_help.'.$modeOption) }}</span></label>
                            @endforeach
                        </fieldset>
                        <p>{{ __('csv-import.matching') }}</p>
                        <x-filament::button wire:click="previewImport" wire:loading.attr="disabled">{{ __('csv-import.preview') }}</x-filament::button>
                    </div>
                </section>
            @endif
        @endif
        @if($preview)
            <section class="hh-section">
                <div class="hh-section-head"><h2>{{ __('csv-import.preview') }}</h2></div>
                <p class="hh-note">{{ __('csv-import.preview_help') }}</p>
                <div class="hh-control hh-note">@foreach($preview['counts'] as $action => $count)<span>{{ __('csv-import.actions.'.$action) }}: <strong>{{ $count }}</strong></span>@endforeach</div>
                @foreach($preview['errors'] as $error)<p role="alert" class="hh-warning">{{ $error }}</p>@endforeach
                <div class="hh-scroll" tabindex="0" role="region" aria-label="{{ __('csv-import.preview') }}"><table class="hh-table">
                    <thead><tr><th>{{ __('csv-import.row') }}</th><th>{{ __('expenses.fields.name') }}</th><th>{{ __('csv-import.result') }}</th><th>{{ __('csv-import.details') }}</th></tr></thead>
                    <tbody>@foreach($preview['rows'] as $row)<tr><td>{{ $row['line'] }}</td><td>{{ $row['name'] }}</td><td>{{ __('csv-import.actions.'.$row['action']) }} @if($row['id']) #{{ $row['id'] }} @endif</td><td>
                        @foreach($row['errors'] as $field => $messages)@foreach($messages as $message)<p class="whitespace-normal">{{ $field }}: {{ $message }}</p>@endforeach @endforeach
                        @if($row['attributes'])
                            @php $attributes = $row['attributes']; @endphp
                            {{ \App\Support\Money::format($attributes['amount_cents']) }} · {{ $attributes['start_month'] }} · {{ $attributes['interval_months'] }}
                            <details class="whitespace-normal min-w-64 max-w-xl"><summary class="hh-link cursor-pointer">{{ __('csv-import.configuration') }}</summary><dl class="grid gap-2 py-3">
                                <div><dt>{{ __('expenses.fields.payer') }}</dt><dd>{{ $attributes['payer_id'] === null ? __('expenses.joint_account.name') : ($participants[$attributes['payer_id']] ?? '—') }}</dd></div>
                                <div><dt>{{ __('expenses.fields.split_mode') }}</dt><dd>{{ \App\Models\Expense::modeLabels()[$attributes['split_mode']] }}</dd></div>
                                <div><dt>{{ __('expenses.fields.shares') }}</dt><dd>@foreach($attributes['shares'] as $share)<p>{{ $participants[$share['participant_id']] ?? '—' }} @if(isset($share['percentage'])) ({{ $share['percentage'] }}%) @endif</p>@endforeach</dd></div>
                                <div><dt>{{ __('expenses.export.columns.end') }}</dt><dd>{{ $attributes['end_month'] ?? __('schedule.unlimited') }}</dd></div>
                                <div><dt>{{ __('expenses.export.columns.accounting') }}</dt><dd>{{ __($attributes['monthly_distribution'] ? 'schedule.monthly_distribution' : 'schedule.on_due_date') }}</dd></div>
                                <div><dt>{{ __('expenses.export.columns.budget') }}</dt><dd>{{ $budgets[$attributes['budget_id']] ?? '—' }}</dd></div>
                                <div><dt>{{ __('expenses.export.columns.savings') }}</dt><dd>{{ $budgets[$attributes['savings_budget_id']] ?? '—' }}</dd></div>
                                <div><dt>{{ __('expenses.export.columns.prices') }}</dt><dd>@foreach($attributes['price_changes'] as $price)<p>{{ $price['month'] }}: {{ $price['amount'] }} EUR</p>@endforeach</dd></div>
                                <div><dt>{{ __('expenses.fields.notes') }}</dt><dd class="whitespace-pre-wrap break-words">{{ $attributes['notes'] }}</dd></div>
                            </dl></details>
                        @endif
                    </td></tr>@endforeach
                    @foreach($preview['removals'] as $removal)<tr><td>—</td><td>{{ $removal['name'] }} (#{{ $removal['id'] }})</td><td>{{ __('csv-import.actions.remove') }}</td><td>{{ $removal['blocked'] ? __('csv-import.protected') : '' }}</td></tr>@endforeach
                    </tbody>
                </table></div>
                <div class="hh-note space-y-4">
                    @if($preview['counts']['error'] || $preview['errors'])
                        <p role="alert">{{ __('csv-import.fix_errors') }}</p>
                    @else
                        {{ $this->applyImportAction }}
                    @endif
                </div>
            </section>
        @endif
        @error('preview')<p role="alert" class="hh-warning">{{ $message }}</p>@enderror
        @error('confirmed')<p role="alert" class="hh-warning">{{ $message }}</p>@enderror
        @error('mode')<p role="alert" class="hh-warning">{{ $message }}</p>@enderror
        @if($errors->any())<ul role="alert" class="hh-warning">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>@endif
        <x-filament::button color="gray" wire:click="cancelImport">{{ __('csv-import.cancel') }}</x-filament::button>
    </div>
</x-filament-panels::page>
