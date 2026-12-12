<?php

namespace App\Listeners;

use App\Mail\WelcomeMail;
use App\Models\User;
use App\Services\Mail\StoreMailer;
use Illuminate\Auth\Events\Registered;

/**
 * Welcome email for new customer accounts. Any sign-up flow (website/app register, and later
 * Google sign-in when it creates a new user) only needs to fire `event(new Registered($user))`.
 */
class SendWelcomeEmail
{
    public function __construct(private readonly StoreMailer $mailer) {}

    public function handle(Registered $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $this->mailer->send($event->user->email, new WelcomeMail($event->user));
    }
}
