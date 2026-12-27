<x-filament-panels::page>
    <div class="hh-stack">
        <div class="hh-hero">
            <div><div class="hh-kicker">{{ __('settlement.hero.kicker') }}</div><h2>{{ __('settlement.hero.title') }}</h2><p>{{ __('settlement.hero.text') }}</p></div>
            @php $navigation = $this->monthNavigation; @endphp
            <div class="hh-picker hh-month-picker">
                @if($navigation['previous'])
                    <a class="hh-month-arrow" href="{{ static::getUrl(['month' => $navigation['previous']]) }}" wire:click.prevent="selectMonth('{{ $navigation['previous'] }}')" aria-label="{{ __('settlement.picker.previous') }}" title="{{ __('settlement.picker.previous') }}">
                        <x-filament::icon icon="heroicon-o-chevron-left" class="hh-icon" />
                    </a>
                @endif
                @php $selectedYear = (int) substr($month, 0, 4); $years = range(min(2020, $selectedYear), min(2100, max((int) now()->format('Y') + 3, $selectedYear))); @endphp
                <label>{{ __('settlement.picker.month') }}<br><select aria-label="{{ __('settlement.picker.month') }}" class="hh-input" wire:model.live="monthPicker">
                    @foreach(__('settlement.months') as $i => $name)
                        <option value="{{ $i + 1 }}">{{ $name }}</option>
                    @endforeach
                </select></label>
                <label>{{ __('settlement.picker.year') }}<br><select aria-label="{{ __('settlement.picker.year') }}" class="hh-input" wire:model.live="yearPicker">
                    @foreach($years as $year)
                        <option value="{{ $year }}">{{ $year }}</option>
                    @endforeach
                </select></label>
                @if($navigation['next'])
                    <a class="hh-month-arrow" href="{{ static::getUrl(['month' => $navigation['next']]) }}" wire:click.prevent="selectMonth('{{ $navigation['next'] }}')" aria-label="{{ __('settlement.picker.next') }}" title="{{ __('settlement.picker.next') }}">
                        <x-filament::icon icon="heroicon-o-chevron-right" class="hh-icon" />
                    </a>
                @endif
            </div>
            <nav class="hh-month-shortcuts" aria-label="{{ __('settlement.picker.shortcuts') }}">
                @foreach($navigation['months'] as $shortcut)
                    <a href="{{ static::getUrl(['month' => $shortcut['value']]) }}" wire:click.prevent="selectMonth('{{ $shortcut['value'] }}')" @if($shortcut['value'] === $month) aria-current="date" @endif>{{ $shortcut['label'] }}</a>
                @endforeach
            </nav>
        </div>
        @if($problem)
            <div role="alert" class="hh-warning">{{ $problem }} <a class="hh-link" href="{{ \App\Filament\Resources\Participants\ParticipantResource::getUrl() }}">{{ __('settlement.manage_participants') }}</a></div>
        @else
            <div class="hh-control">
                <x-filament::dropdown placement="bottom-start" :teleport="true" :shift="true" max-height="24rem">
                    <x-slot name="trigger">
                        <x-filament::button color="gray" icon="heroicon-o-eye" :title="__('settlement.preview.help')">{{ __('settlement.preview.label') }}</x-filament::button>
                    </x-slot>
                    <x-filament::dropdown.list>
                        <x-filament::dropdown.list.item tag="a" target="_blank" :href="route('settlements.preview.pdf', ['month' => $month])" icon="heroicon-o-document-text">
                            {{ __('settlement.preview.household') }}
                        </x-filament::dropdown.list.item>
                        @foreach($report['participants'] as $participant)
                            <x-filament::dropdown.list.item tag="a" target="_blank" :href="route('settlements.participant.preview.pdf', ['month' => $month, 'participant' => $participant['id']])" icon="heroicon-o-user">
                                {{ __('settlement.preview.participant', ['name' => $participant['name']]) }}
                            </x-filament::dropdown.list.item>
                        @endforeach
                    </x-filament::dropdown.list>
                </x-filament::dropdown>
                @if($closing)
                    <span class="hh-badge">{{ __('settlement.closed_badge', ['date' => $closing->closed_at->format('d.m.Y H:i')]) }}</span>
                    <x-filament::button tag="a" href="{{ route('closings.pdf', $closing) }}" icon="heroicon-o-arrow-down-tray">{{ __('settlement.pdf_button') }}</x-filament::button>
                    {{ $this->reopenMonthAction }}
                @else
                    <span class="hh-badge">{{ __('settlement.open_badge', ['month' => \App\Support\Month::format($month)]) }}</span>
                    {{ $this->closeMonthAction }}
                    <span class="hh-muted">{{ __('settlement.close_hint') }}</span>
                @endif
                <span class="hh-muted">{{ __('settlement.planned_note') }}</span>
            </div>
            {{ $this->content }}
        @endif
    </div>
</x-filament-panels::page>
