<?php

namespace App\Actions\Platform;

use App\Models\PlatformUser;
use App\Support\PlatformCredentials;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Creates a person of the platform with a generated password, handed back once and stored only as a hash.
 * The authenticator app is set up by the person, on the first access.
 */
class CreatePlatformUser
{
    /**
     * @throws PlatformActionNotAllowed when a value is refused; nothing is created
     */
    public function handle(string $name, string $email): PlatformCredentials
    {
        $name = trim($name);
        $email = PlatformUser::normalizeEmail($email);

        $this->validate($name, $email);

        $credentials = PlatformCredentials::generateFor($email);

        try {
            DB::connection((string) config('tenancy.database.central_connection'))->transaction(
                fn (): PlatformUser => PlatformUser::query()->create([
                    'name' => $name,
                    'email' => $email,
                    'password' => $credentials->password,
                ]),
            );
        } catch (UniqueConstraintViolationException) {
            // Somebody else took the e-mail after the check: the unique index decides.
            throw $this->taken($email);
        }

        return $credentials;
    }

    /**
     * @throws PlatformActionNotAllowed
     */
    private function validate(string $name, string $email): void
    {
        if ($name === '' || Str::length($name) > 255) {
            throw PlatformActionNotAllowed::refused(PlatformActionNotAllowed::FIELD_NAME, 'informe um nome de até 255 caracteres.');
        }

        if (Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255']])->fails()) {
            throw PlatformActionNotAllowed::refused(PlatformActionNotAllowed::FIELD_EMAIL, "\"{$email}\" não é um e-mail válido.");
        }

        if (PlatformUser::query()->where('email', $email)->exists()) {
            throw $this->taken($email);
        }
    }

    private function taken(string $email): PlatformActionNotAllowed
    {
        return PlatformActionNotAllowed::refused(PlatformActionNotAllowed::FIELD_EMAIL, "\"{$email}\" já é de uma pessoa da plataforma.");
    }
}
