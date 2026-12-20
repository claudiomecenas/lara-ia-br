<?php

namespace App\Actions\Whatsapp;

use App\Support\TenantSettings;
use Illuminate\Support\Str;

/**
 * Replaces the verification code of the started company by another one: the old code stops being accepted
 * on the very next read, so the webhook has to be confirmed at Meta again with the new one.
 */
class RotateWhatsappVerifyToken
{
    public function handle(): string
    {
        $current = TenantSettings::whatsappVerifyToken();

        do {
            $generated = Str::random(EnsureWhatsappVerifyToken::LENGTH);
        } while ($generated === $current);

        TenantSettings::setWhatsappVerifyToken($generated);

        return $generated;
    }
}
