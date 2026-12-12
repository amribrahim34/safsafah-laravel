<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PasswordResetMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public string $url,
        public string $lang = 'ar',
        public int $expiresInMinutes = 60,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->lang === 'en'
            ? 'Reset your Safsafah password'
            : 'إعادة تعيين كلمة المرور في صفصافة');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.password-reset');
    }
}
