<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Rejects addresses that are syntactically valid but obviously not a real inbox:
 * reserved test domains, "no email" style placeholders, and the addresses the app
 * makes up for guest checkouts (<mobile>@guest.safsafah.com).
 */
class RealEmail implements ValidationRule
{
    /** Domains that never receive mail, or that the app itself fills in. */
    private const BLOCKED_DOMAINS = [
        'example.com', 'example.org', 'example.net',
        'test.com', 'test.net', 'test.org',
        'email.com', 'mail.test', 'domain.com',
        'localhost', 'guest.safsafah.com',
        'mailinator.com', 'yopmail.com', 'tempmail.com', '10minutemail.com', 'guerrillamail.com',
    ];

    /** Reserved top-level names (RFC 2606 / 6761). */
    private const BLOCKED_TLDS = ['test', 'example', 'invalid', 'localhost', 'local'];

    /** Local parts people type when they don't want to give an address. */
    private const BLOCKED_LOCAL_PARTS = [
        'noemail', 'no-email', 'no_email', 'no.email', 'nomail', 'no-mail',
        'none', 'null', 'nil', 'na', 'n-a', 'test', 'tester', 'testing',
        'email', 'mail', 'example', 'fake', 'dummy', 'asdf', 'xxx', 'abc',
        'noreply', 'no-reply', 'donotreply',
    ];

    public static function isPlaceholder(?string $email): bool
    {
        $email = strtolower(trim((string) $email));

        if (! str_contains($email, '@')) {
            return true;
        }

        [$local, $domain] = explode('@', $email, 2);
        $tld = str_contains($domain, '.') ? substr($domain, strrpos($domain, '.') + 1) : $domain;

        return in_array($domain, self::BLOCKED_DOMAINS, true)
            || str_ends_with($domain, '.guest.safsafah.com')
            || in_array($tld, self::BLOCKED_TLDS, true)
            || in_array($local, self::BLOCKED_LOCAL_PARTS, true);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || self::isPlaceholder($value)) {
            $fail(__('website/gift_wheel.email_placeholder'));
        }
    }
}
