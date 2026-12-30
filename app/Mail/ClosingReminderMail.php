<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** A brief administrator reminder without statements, amounts or participant details. */
class ClosingReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    /** Keep the target month, its authenticated overview link and an optional automatic closing deadline. */
    public function __construct(public string $month, public string $url, public ?string $automaticClosingDeadline = null) {}

    /** Translate the subject using the recipient's selected mail language. */
    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.closing_reminder.subject', ['app' => config('app.name'), 'month' => $this->month]));
    }

    /** Use the shared application mail card and its plain-text alternative. */
    public function content(): Content
    {
        return new Content(view: 'emails.closing-reminder', text: 'emails.closing-reminder-text');
    }
}
