{{ __('mail.closing_reminder.title') }}

{{ __('mail.closing_reminder.body', ['month' => \App\Support\Month::format($month)]) }}

@if ($automaticClosingDeadline)
{{ __('mail.closing_reminder.automatic_deadline', ['deadline' => $automaticClosingDeadline]) }}

@endif
{{ __('mail.closing_reminder.button') }}: {{ $url }}

{{ __('mail.closing_reminder.footer') }}
