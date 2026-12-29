{{ __('mail.closing_reminder.title') }}

{{ __('mail.closing_reminder.body', ['month' => \App\Support\Month::format($month)]) }}

{{ __('mail.closing_reminder.button') }}: {{ $url }}

{{ __('mail.closing_reminder.footer') }}
