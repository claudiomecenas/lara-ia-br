<?php

namespace App\Support;

/**
 * Finds email addresses in free text (a client's WhatsApp messages) and spots likely typos.
 */
class EmailExtractor
{
    private const PATTERN = '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/u';

    /** Wrong top-level ending => right one. */
    private const ENDING_FIXES = [
        '.con' => '.com',
        '.cmo' => '.com',
        '.comm' => '.com',
        '.combr' => '.com.br',
    ];

    /**
     * @return list<string> unique, lowercase, in order of appearance, without ignored addresses
     */
    public static function extract(string $text): array
    {
        preg_match_all(self::PATTERN, $text, $matches);

        $found = [];

        foreach ($matches[0] as $candidate) {
            $email = ContactEmails::normalize(rtrim($candidate, '.,;:)!?'));

            if (mb_strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false || self::isIgnored($email)) {
                continue;
            }

            $found[$email] = $email;
        }

        return array_values($found);
    }

    /**
     * True for an address of an ignored domain (the company's own, tests) or of an automatic sender.
     */
    public static function isIgnored(string $email): bool
    {
        $email = ContactEmails::normalize($email);

        if (! str_contains($email, '@')) {
            return false;
        }

        [$local, $domain] = explode('@', $email, 2);

        /** @var list<string> $ignoredDomains */
        $ignoredDomains = array_map(ContactEmails::normalize(...), (array) config('marketing.ignored_email_domains', []));
        /** @var list<string> $ignoredLocals */
        $ignoredLocals = array_map(ContactEmails::normalize(...), (array) config('marketing.ignored_local_parts', []));

        return in_array($domain, $ignoredDomains, true) || in_array($local, $ignoredLocals, true);
    }

    /**
     * The probable correction of a misspelled address, or null when it looks fine.
     */
    public static function suspectedTypo(string $email): ?string
    {
        $email = ContactEmails::normalize($email);

        if (substr_count($email, '@') !== 1) {
            return null;
        }

        [$local, $domain] = explode('@', $email);
        $fixed = $domain;

        foreach (self::ENDING_FIXES as $wrong => $right) {
            if (str_ends_with($fixed, $wrong)) {
                $fixed = substr($fixed, 0, -strlen($wrong)).$right;
                break;
            }
        }

        /** @var array<string, string> $map */
        $map = (array) config('marketing.typo_domains', []);
        $fixed = $map[$fixed] ?? $fixed;

        return $fixed === $domain ? null : "{$local}@{$fixed}";
    }
}
