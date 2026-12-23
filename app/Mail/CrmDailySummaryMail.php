<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

/** The admins' morning list. Names and counts only: the numbers stay in the dashboard. */
class CrmDailySummaryMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Collection $orders, public Collection $reminders) {}

    public function envelope(): Envelope
    {
        $count = $this->orders->count() + $this->reminders->count();

        return new Envelope(subject: "متابعة النهارده: {$count} مستنيينك");
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.crm-daily-summary',
            with: ['url' => rtrim((string) config('app.admin_url'), '/').'/follow-up'],
        );
    }
}
