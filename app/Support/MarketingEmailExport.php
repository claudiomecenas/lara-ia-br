<?php

namespace App\Support;

use App\Enums\MarketingConsent;
use App\Models\Contact;
use App\Models\ContactEmail;
use Closure;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The emails of the customer base as the Brevo imports them: one row per distinct active
 * address (the lowest contact id keeps it), without simulation, trashed or "does not want to
 * receive" contacts. Rows come one by one so the whole base never sits in memory.
 */
class MarketingEmailExport
{
    public const array HEADER = ['EMAIL', 'NOME', 'SOBRENOME', 'SMS', 'UF', 'CIDADE'];

    /**
     * @param  Builder<Contact>|null  $contacts  the already filtered contacts; null is the whole base
     * @return Generator<int, array{EMAIL: string, NOME: string, SOBRENOME: string, SMS: string, UF: string, CIDADE: string}>
     */
    public static function rows(?Builder $contacts = null): Generator
    {
        $seen = [];
        $withPhone = [];

        $rows = ContactEmail::query()
            ->active()
            ->join('contacts', 'contacts.id', '=', 'contact_emails.contact_id')
            ->whereNull('contacts.deleted_at')
            ->where('contacts.is_simulation', false)
            ->where('contacts.marketing_consent', '!=', MarketingConsent::Refused->value)
            ->when($contacts !== null, fn ($query) => $query->whereIn(
                'contact_emails.contact_id',
                $contacts->clone()->reorder()->select('contacts.id')->toBase(),
            ))
            ->orderBy('contact_emails.contact_id')
            ->orderBy('contact_emails.id')
            ->select(['contact_emails.contact_id', 'contact_emails.email', 'contacts.name', 'contacts.phone', 'contacts.uf', 'contacts.city'])
            ->toBase()
            ->lazy(1000);

        foreach ($rows as $row) {
            $email = (string) $row->email;

            if (isset($seen[$email])) {
                continue;
            }

            $seen[$email] = true;
            $parts = preg_split('/\s+/', trim((string) $row->name), 2) ?: [''];

            // The Brevo wants SMS unique: only the contact's first exported row carries the phone.
            $contactId = (int) $row->contact_id;
            $sms = isset($withPhone[$contactId]) ? '' : (string) $row->phone;
            $withPhone[$contactId] = true;

            yield [
                'EMAIL' => $email,
                'NOME' => self::safe($parts[0]),
                'SOBRENOME' => self::safe($parts[1] ?? ''),
                'SMS' => $sms,
                'UF' => (string) $row->uf,
                'CIDADE' => self::safe((string) $row->city),
            ];
        }
    }

    /**
     * The download name: the product's name (`app.name`) as a slug, then the local day.
     */
    public static function fileName(): string
    {
        $parts = array_filter(['emails', Str::slug((string) config('app.name')), LocalTime::now()->format('Y-m-d')]);

        return implode('-', $parts).'.csv';
    }

    /**
     * The CSV body (BOM, semicolons, header, rows), written once for the route and the page action.
     *
     * @param  Builder<Contact>|null  $contacts
     */
    public static function stream(?Builder $contacts = null): Closure
    {
        return function () use ($contacts): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                throw new RuntimeException('Could not open the output stream.');
            }

            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, self::HEADER, ';', '"', '');

            foreach (self::rows($contacts) as $row) {
                fputcsv($out, $row, ';', '"', '');
            }

            fclose($out);
        };
    }

    /**
     * Free text never starts with a spreadsheet formula character (`=`, `+`, `-`, `@`).
     */
    private static function safe(string $value): string
    {
        return (string) preg_replace('/^[\s=+\-@]+/u', '', trim($value));
    }
}
