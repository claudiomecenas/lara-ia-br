<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Copies the `contacts.email` that already existed to `contact_emails`. Plain query builder on
 * purpose: no model events, safe to run from a migration. Simulation contacts are left out.
 * Idempotent: an email already on the contact is ignored.
 */
final class ContactEmailBackfill
{
    /**
     * @return int rows created
     */
    public static function run(): int
    {
        $created = 0;

        DB::table('contacts')
            ->where('is_simulation', false)
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->chunkById(500, function ($contacts) use (&$created): void {
                $now = now();
                $rows = [];

                foreach ($contacts as $contact) {
                    $email = mb_strtolower(trim((string) $contact->email));

                    if ($email === '') {
                        continue;
                    }

                    $rows[] = [
                        'contact_id' => $contact->id,
                        'email' => $email,
                        'source' => $contact->source === 'jetsales' ? 'jetsales' : 'manual',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                if ($rows !== []) {
                    $created += DB::table('contact_emails')->insertOrIgnore($rows);
                }
            });

        return $created;
    }
}
