<x-mail-layout :logo="$message->embed(public_path('brand/splitnest-icon-512.png'))">
    <h1 style="margin:0 0 16px;font-size:22px;line-height:1.3;color:#123E45;">{{ __('mail.closing_reminder.title') }}</h1>
    <p style="margin:0 0 24px;">{{ __('mail.closing_reminder.body', ['month' => \App\Support\Month::format($month)]) }}</p>
    @if ($automaticClosingDeadline)
        <p style="margin:0 0 24px;">{{ __('mail.closing_reminder.automatic_deadline', ['deadline' => $automaticClosingDeadline]) }}</p>
    @endif
    <p style="margin:0 0 24px;text-align:center;">
        <a href="{{ $url }}" style="display:inline-block;background:#15816F;color:#ffffff;text-decoration:none;font-weight:600;font-size:15px;padding:13px 32px;border-radius:8px;">{{ __('mail.closing_reminder.button') }}</a>
    </p>
    <p style="margin:0 0 24px;font-size:13px;color:#557b78;"><a href="{{ $url }}" style="color:#15816F;word-break:break-all;">{{ $url }}</a></p>
    <p style="margin:0;font-size:12px;color:#8aa5a2;">{{ __('mail.closing_reminder.footer') }}</p>
</x-mail-layout>
