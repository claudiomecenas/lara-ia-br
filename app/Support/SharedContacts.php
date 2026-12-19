<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Address book contacts a client shares on WhatsApp, read defensively from the Meta payload.
 * The shared phone is only text inside the message: it never becomes a Contact.
 *
 * @phpstan-type SharedContact array{name: string, organization: ?string, phones: list<array{phone: string, label: ?string}>, emails: list<string>}
 */
final class SharedContacts
{
    public const int MAX_CONTACTS = 10;

    public const int MAX_PHONES = 10;

    public const int MAX_EMAILS = 5;

    public const int MAX_NAME = 150;

    public const string NO_NAME = 'Contato sem nome';

    /**
     * @return list<SharedContact>
     */
    public static function fromMeta(mixed $contacts): array
    {
        if (! is_array($contacts)) {
            return [];
        }

        $result = [];

        foreach ($contacts as $contact) {
            if (! is_array($contact)) {
                continue;
            }

            $result[] = self::contact($contact);

            if (count($result) === self::MAX_CONTACTS) {
                break;
            }
        }

        return $result;
    }

    /**
     * One line per contact; e-mails are never part of it (the e-mail harvest reads the body).
     *
     * @param  list<SharedContact>  $contacts
     */
    public static function body(array $contacts): string
    {
        if ($contacts === []) {
            return '[Contato]';
        }

        return implode("\n", array_map(
            fn (array $contact): string => 'Contato: '.implode(', ', [
                $contact['name'],
                ...array_map(fn (array $phone): string => self::displayPhone($phone['phone']), $contact['phones']),
            ]),
            $contacts,
        ));
    }

    public static function displayPhone(string $phone): string
    {
        $canonical = PhoneNormalizer::key($phone);

        return $canonical === null ? trim($phone) : (PhoneNormalizer::format($canonical) ?? trim($phone));
    }

    public static function copyValue(string $phone): string
    {
        return PhoneNormalizer::key($phone) ?? trim($phone);
    }

    /**
     * @param  array<mixed>  $contact
     * @return SharedContact
     */
    private static function contact(array $contact): array
    {
        $name = is_array($contact['name'] ?? null) ? $contact['name'] : [];
        $org = is_array($contact['org'] ?? null) ? $contact['org'] : [];

        $name = self::text($name['formatted_name'] ?? null)
            ?? self::text(implode(' ', array_filter([self::text($name['first_name'] ?? null), self::text($name['last_name'] ?? null)])))
            ?? self::NO_NAME;

        return [
            'name' => mb_substr($name, 0, self::MAX_NAME),
            'organization' => ($company = self::text($org['company'] ?? null)) === null ? null : mb_substr($company, 0, self::MAX_NAME),
            'phones' => self::phones($contact['phones'] ?? null),
            'emails' => self::emails($contact['emails'] ?? null),
        ];
    }

    /**
     * @return list<array{phone: string, label: ?string}>
     */
    private static function phones(mixed $raw): array
    {
        $phones = [];

        foreach (is_array($raw) ? $raw : [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $phone = self::text($item['phone'] ?? null);
            $waId = self::text($item['wa_id'] ?? null);

            // The phone comes as typed in the sender's address book, often in national format;
            // the wa_id has the full international digits. Without a country prefix the typed
            // number would be read as Brazilian, so the wa_id wins.
            if ($phone === null && $waId !== null) {
                $phone = '+'.$waId;
            } elseif ($phone !== null && $waId !== null && ctype_digit($waId) && ! str_starts_with($phone, '+') && ! str_starts_with($phone, '00')) {
                $phone = '+'.$waId;
            }

            if ($phone === null) {
                continue;
            }

            $phones[] = ['phone' => $phone, 'label' => self::label(self::text($item['type'] ?? null))];

            if (count($phones) === self::MAX_PHONES) {
                break;
            }
        }

        return $phones;
    }

    /**
     * @return list<string>
     */
    private static function emails(mixed $raw): array
    {
        $emails = [];

        foreach (is_array($raw) ? $raw : [] as $item) {
            $email = is_array($item) ? self::text($item['email'] ?? null) : null;

            if ($email === null) {
                continue;
            }

            $emails[] = $email;

            if (count($emails) === self::MAX_EMAILS) {
                break;
            }
        }

        return $emails;
    }

    private static function label(?string $type): ?string
    {
        return match (strtoupper($type ?? '')) {
            'CELL', 'MOBILE', 'IPHONE' => 'Celular',
            'WORK' => 'Trabalho',
            'HOME' => 'Casa',
            'MAIN' => 'Principal',
            default => null,
        };
    }

    private static function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = Str::squish($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
