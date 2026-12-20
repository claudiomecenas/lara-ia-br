<?php

namespace App\Actions\Whatsapp;

use App\Support\TenantSettings;
use Illuminate\Support\Str;

/**
 * The verification code of the started company, the text Meta sends back in `hub.verify_token`: the stored
 * one, or a new one of 40 characters when the company has none yet. The product generates it; nobody types it.
 */
class EnsureWhatsappVerifyToken
{
    public const int LENGTH = 40;

    public function handle(): string
    {
        $current = TenantSettings::whatsappVerifyToken();

        if ($current !== null) {
            return $current;
        }

        $generated = Str::random(self::LENGTH);

        TenantSettings::setWhatsappVerifyToken($generated);

        return $generated;
    }
}
