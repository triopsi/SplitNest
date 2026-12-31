@php $preview = $this->closingSchedulePreview(); @endphp
<section class="sn-closing-timeline" aria-label="{{ __('settings.timeline.title') }}">
    <header class="sn-timeline-header">
        <div>
            <h3>{{ __('settings.timeline.title') }}</h3>
            <p>{{ __('settings.timeline.description') }}</p>
        </div>
        <div class="sn-timeline-picker">
            <label for="closing-preview-{{ $previewId }}">{{ __('settings.timeline.month') }}</label>
            <x-filament::input.wrapper>
                <x-filament::input id="closing-preview-{{ $previewId }}" type="month" min="2000-01" max="2100-12" wire:model.live="closingPreviewMonth" />
            </x-filament::input.wrapper>
        </div>
    </header>
    <div aria-live="polite" aria-atomic="true">
        @if(! $preview['validMonth'])
            <p class="sn-timeline-warning">{{ __('settings.timeline.invalid_month') }}</p>
        @else
            <div class="sn-timeline-axis" aria-hidden="true">
                <div class="sn-timeline-months">
                    @foreach($preview['months'] as $segment)
                        <div @class(['sn-timeline-month', 'sn-timeline-target' => $segment['target']]) style="width:{{ $segment['width'] }}%">
                            <strong>{{ $segment['label'] }}</strong>
                            <span>{{ __('settings.timeline.'.($segment['target'] ? 'target' : ($loop->first ? 'previous' : 'next'))) }}</span>
                        </div>
                    @endforeach
                </div>
                <div class="sn-timeline-track"></div>
                @foreach($preview['events'] as $event)
                    <span class="sn-timeline-point sn-timeline-{{ $event['kind'] }}" style="left:{{ $event['position'] }}%"></span>
                @endforeach
            </div>
            @if($preview['invalid'])
                <p class="sn-timeline-warning">{{ __('settings.timeline.invalid_schedule') }}</p>
            @elseif($preview['conflict'])
                <p class="sn-timeline-warning">{{ __('settings.automatic_closing_order_error') }}</p>
            @endif
            @if($preview['events'])
                <ol class="sn-timeline-events">
                    @foreach($preview['events'] as $event)
                        <li class="sn-timeline-event sn-timeline-{{ $event['kind'] }}" data-schedule-event="{{ $event['kind'] }}">
                            <strong><span class="sn-timeline-swatch" aria-hidden="true"></span>{{ __('settings.timeline.'.$event['kind']) }}</strong>
                            <time datetime="{{ $event['datetime'] }}">{{ $event['label'] }}</time>
                            @if($event['clamped'])
                                <span class="sn-timeline-clamped">{{ __('settings.timeline.clamped') }}</span>
                            @endif
                        </li>
                    @endforeach
                </ol>
                @if(! ($this->data['closing_reminder_enabled'] ?? false))
                    <p class="sn-timeline-muted">{{ __('settings.timeline.reminder_disabled') }}</p>
                @endif
                @if(! ($this->data['automatic_closing_enabled'] ?? false))
                    <p class="sn-timeline-muted">{{ __('settings.timeline.closing_disabled') }}</p>
                @endif
            @elseif(! $preview['invalid'])
                <p class="sn-timeline-muted">{{ __('settings.timeline.empty') }}</p>
            @endif
        @endif
        <p class="sn-timeline-note">{{ __('settings.timeline.note', ['timezone' => config('app.timezone')]) }}</p>
    </div>
</section>
