<?php

namespace App\Actions\Platform;

use App\Models\PlatformUser;
use App\Support\PlatformCredentials;
use App\Support\PlatformSessions;
use Illuminate\Support\Facades\DB;

/**
 * Gives a person of the platform a new generated password, handed back once. The old one stops working and
 * every open session of the person ends; the authenticator stays as it is.
 */
class ResetPlatformUserPassword
{
    /**
     * @throws PlatformActionNotAllowed when the e-mail is of nobody; nothing is changed
     */
    public function handle(string $email): PlatformCredentials
    {
        $email = PlatformUser::normalizeEmail($email);

        $person = PlatformUser::query()->where('email', $email)->first()
            ?? throw PlatformActionNotAllowed::unknownPerson($email);

        $credentials = PlatformCredentials::generateFor($person->email);

        DB::connection((string) config('tenancy.database.central_connection'))->transaction(function () use ($person, $credentials): void {
            $person->update(['password' => $credentials->password]);

            PlatformSessions::endFor($person);
        });

        return $credentials;
    }
}
