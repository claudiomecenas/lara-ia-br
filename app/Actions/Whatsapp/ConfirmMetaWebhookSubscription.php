<?php

namespace App\Actions\Whatsapp;

use App\Support\TenantSettings;
use SensitiveParameter;

/**
 * Decides whether Meta may subscribe the webhook of the started company: the mode has to be `subscribe` and the
 * code has to be the verification code of this company, compared in constant time. A company with no code
 * accepts no subscription.
 */
class ConfirmMetaWebhookSubscription
{
    public const string SUBSCRIBE_MODE = 'subscribe';

    public function handle(?string $mode, #[SensitiveParameter] ?string $token): bool
    {
        if ($mode !== self::SUBSCRIBE_MODE || $token === null || $token === '') {
            return false;
        }

        $verifyToken = TenantSettings::whatsappVerifyToken();

        return $verifyToken !== null && hash_equals($verifyToken, $token);
    }
}
