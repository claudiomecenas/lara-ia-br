<?php

namespace App\Support;

use App\Enums\LaraTransferClientType;
use App\Enums\MarketingConsent;
use App\Models\Contact;
use App\Models\ContactEmail;
use Closure;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;

/**
 * The emails of the customer base as the Brevo imports them: one row per distinct active
 * address (the lowest contact id keeps it), without simulation, trashed or "does not want to
 * receive" contacts. Rows come one by one so the whole base never sits in memory.
 */
class MarketingEmailExport
{
    public const array HEADER = ['EMAIL', 'NOME', 'SOBRENOME', 'SMS', 'UF', 'CIDADE', 'CLIENTE', 'TIPO_CLIENTE', 'TRANSFERS'];

    /**
     * @param  Builder<Contact>|null  $contacts  the already filtered contacts; null is the whole base
     * @return Generator<int, array{EMAIL: string, NOME: string, SOBRENOME: string, SMS: string, UF: string, CIDADE: string, CLIENTE: string, TIPO_CLIENTE: string, TRANSFERS: string}>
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
            ->select(['contact_emails.contact_id', 'contact_emails.email', 'contacts.name', 'contacts.phone', 'contacts.uf', 'contacts.city', 'contacts.laratransfer_client_id', 'contacts.laratransfer_client_type', 'contacts.laratransfer_transfers'])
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

            $isClient = $row->laratransfer_client_id !== null;
            $type = $row->laratransfer_client_type;

            yield [
                'EMAIL' => $email,
                'NOME' => self::safe($parts[0]),
                'SOBRENOME' => self::safe($parts[1] ?? ''),
                'SMS' => $sms,
                'UF' => (string) $row->uf,
                'CIDADE' => self::safe((string) $row->city),
                'CLIENTE' => $isClient ? 'SIM' : 'NAO',
                'TIPO_CLIENTE' => $isClient && $type !== null ? (LaraTransferClientType::tryFrom((string) $type)?->csv() ?? '') : '',
                'TRANSFERS' => $isClient ? (string) (int) $row->laratransfer_transfers : '',
            ];
        }
    }

    /**
     * The download name; the client filter (true, false or none) narrows the name.
     */
    public static function fileName(?bool $clients): string
    {
        $cut = match ($clients) {
            true => 'clientes-',
            false => 'nao-clientes-',
            null => '',
        };

        return 'emails-lara-atende-'.$cut.LocalTime::now()->format('Y-m-d').'.csv';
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
