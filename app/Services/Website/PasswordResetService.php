<?php

namespace App\Services\Website;

use App\Mail\PasswordResetMail;
use App\Models\User;
use App\Services\Mail\StoreMailer;
use App\Support\EmailAddress;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Forgot / reset password for website customers.
 *
 * The customer can ask by email or by mobile. Either way the link goes to the email on the
 * account, and only when that address is a real mailbox (guest-checkout accounts carry a
 * placeholder email and get nothing). The caller always gets the same answer, so the
 * endpoint never tells whether an account exists.
 */
class PasswordResetService
{
    public function __construct(private readonly StoreMailer $mailer) {}

    public function sendResetLink(?string $email, ?string $mobile, string $locale = 'ar'): void
    {
        $user = $email
            ? User::where('email', $email)->first()
            : User::where('mobile', $mobile)->first();

        if (! $user || ! EmailAddress::isDeliverable($user->email)) {
            return;
        }

        $broker = Password::broker();

        // One email per account per throttle window (config auth.passwords.users.throttle).
        if ($broker->getRepository()->recentlyCreatedToken($user)) {
            return;
        }

        $token = $broker->createToken($user);

        $url = config('mail.store.frontend_url').'/'.$locale.'/reset-password?'.http_build_query([
            'token' => $token,
            'email' => $user->email,
        ]);

        $this->mailer->send($user->email, new PasswordResetMail(
            $user,
            $url,
            $locale,
            (int) config('auth.passwords.users.expire', 60),
        ));
    }

    /**
     * @return bool false when the link is invalid, expired or for an unknown email.
     */
    public function reset(string $email, string $token, string $password): bool
    {
        $status = Password::broker()->reset(
            ['email' => $email, 'token' => $token, 'password' => $password],
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                // Sign the account out everywhere: old sessions may belong to whoever had the password.
                $user->tokens()->delete();

                event(new PasswordReset($user));
            }
        );

        return $status === Password::PASSWORD_RESET;
    }
}
