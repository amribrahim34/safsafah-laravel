<?php

namespace App\Support;

/**
 * Decides whether an address on a customer record belongs to a real mailbox we should write to.
 *
 * Guest checkout creates accounts from a mobile number and fills the email with a placeholder
 * ({mobile}@guest.safsafah.com), and test or imported data often carries reserved or dummy
 * addresses. Sending to those only produces bounces that hurt the sending domain's reputation,
 * so every customer email goes through this check first. The check is offline (no DNS lookups).
 */
final class EmailAddress
{
    /** Domain used for the placeholder email of accounts created by guest checkout. */
    public const GUEST_PLACEHOLDER_DOMAIN = 'guest.safsafah.com';

    /** Domains reserved for documentation/testing (RFC 2606, RFC 6761) or commonly typed as filler. */
    private const RESERVED_DOMAINS = [
        'example.com',
        'example.net',
        'example.org',
        'test.com',
        'localhost',
    ];

    /** Reserved top-level domains that never receive mail on the public internet. */
    private const RESERVED_TLDS = ['test', 'local', 'invalid', 'example', 'localhost'];

    /** Local parts people type when they have no email, or that never read mail. */
    private const DUMMY_LOCAL_PARTS = [
        'noemail',
        'no-email',
        'no_email',
        'no.email',
        'none',
        'null',
        'test',
        'dummy',
        'noreply',
        'no-reply',
        'no_reply',
        'donotreply',
        'do-not-reply',
    ];

    public static function guestPlaceholder(string $mobile): string
    {
        return $mobile.'@'.self::GUEST_PLACEHOLDER_DOMAIN;
    }

    public static function isDeliverable(?string $email): bool
    {
        $email = strtolower(trim((string) $email));

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }

        [$local, $domain] = explode('@', $email, 2);

        // A public mail domain has at least one dot and an alphabetic TLD (rules out "user@intranet", "a@1.2.3.4").
        $labels = explode('.', $domain);
        $tld = end($labels);
        if (count($labels) < 2 || ! preg_match('/^[a-z]{2,}$/', $tld)) {
            return false;
        }

        if (self::isGuestPlaceholderDomain($domain)
            || in_array($domain, self::RESERVED_DOMAINS, true)
            || in_array($tld, self::RESERVED_TLDS, true)) {
            return false;
        }

        // Ignore "+tag" suffixes so "test+1@gmail.com" is treated like "test@gmail.com".
        $baseLocal = explode('+', $local, 2)[0];

        return ! in_array($baseLocal, self::DUMMY_LOCAL_PARTS, true);
    }

    private static function isGuestPlaceholderDomain(string $domain): bool
    {
        return $domain === self::GUEST_PLACEHOLDER_DOMAIN
            || str_ends_with($domain, '.'.self::GUEST_PLACEHOLDER_DOMAIN);
    }
}
