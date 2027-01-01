@php
    $version = (string) config('app.version');
    $changelogUrl = preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?$/D', $version)
        ? 'https://github.com/triopsi/FairSnug/releases/tag/'.rawurlencode('v'.$version)
        : 'https://github.com/triopsi/FairSnug/releases';
@endphp
<footer class="hh-footer">
    <span>{{ config('app.name') }} <a href="{{ $changelogUrl }}" target="_blank" rel="noopener noreferrer" aria-label="{{ __('nav.footer.changelog') }}: v{{ $version }}">v{{ $version }}</a></span>
    <nav aria-label="{{ __('nav.footer.links') }}">
        <a href="https://github.com/triopsi/FairSnug" target="_blank" rel="noopener noreferrer">
            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false">
                <path d="M12 .297a12 12 0 0 0-3.793 23.385c.6.111.82-.261.82-.577v-2.234c-3.338.726-4.043-1.416-4.043-1.416-.546-1.387-1.333-1.756-1.333-1.756-1.09-.745.083-.729.083-.729 1.205.084 1.839 1.237 1.839 1.237 1.071 1.835 2.809 1.305 3.495.998.108-.776.419-1.305.762-1.605-2.665-.305-5.467-1.334-5.467-5.931 0-1.311.469-2.381 1.236-3.221-.124-.303-.536-1.524.117-3.176 0 0 1.008-.322 3.301 1.23a11.52 11.52 0 0 1 6.006 0c2.291-1.552 3.297-1.23 3.297-1.23.655 1.652.243 2.873.119 3.176.77.84 1.235 1.91 1.235 3.221 0 4.609-2.807 5.624-5.479 5.921.43.372.823 1.102.823 2.222v3.293c0 .319.216.694.825.576A12.001 12.001 0 0 0 12 .297Z" />
            </svg>
            GitHub
        </a>
        <a href="https://github.com/triopsi/FairSnug/issues/new/choose" target="_blank" rel="noopener noreferrer">
            <x-filament::icon icon="heroicon-o-chat-bubble-left-right" />
            {{ __('nav.footer.report_issue') }}
        </a>
    </nav>
    <span>{{ __('nav.footer.made_with_love') }}</span>
</footer>
