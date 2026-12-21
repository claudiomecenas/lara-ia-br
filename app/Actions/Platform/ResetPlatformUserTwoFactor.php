<?php

namespace App\Actions\Platform;

use App\Models\PlatformUser;
use App\Support\PlatformSessions;
use Illuminate\Support\Facades\DB;

/**
 * Erases the authenticator of a person of the platform, who sets up a new one on the next access. Every open
 * session of the person ends; the password stays as it is.
 */
class ResetPlatformUserTwoFactor
{
    /**
     * @throws PlatformActionNotAllowed when the e-mail is of nobody; nothing is changed
     */
    public function handle(string $email): void
    {
        $email = PlatformUser::normalizeEmail($email);

        $person = PlatformUser::query()->where('email', $email)->first()
            ?? throw PlatformActionNotAllowed::unknownPerson($email);

        DB::connection((string) config('tenancy.database.central_connection'))->transaction(function () use ($person): void {
            $person->saveAppAuthenticationSecret(null);

            PlatformSessions::endFor($person);
        });
    }
}
