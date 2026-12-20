<?php

namespace App\Actions\Whatsapp;

use App\Support\TenantSettings;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Saves the WhatsApp credentials of the started company: the account at Meta, the access token and the
 * secret of the application. The account is always written; the token and the secret are replaced only when
 * they come filled in, so a form sent with those fields blank keeps what is stored. Nothing here takes a
 * credential away, and nothing is logged. Who may call it is decided by the policy, in the page.
 */
class SaveWhatsappCredentials
{
    private const string INVALID_ACCOUNT = 'O identificador da conta do WhatsApp deve ter só números, com até 40 dígitos.';

    /**
     * @throws WhatsappActionNotAllowed when the account is not made of 1 to 40 digits; nothing is written
     */
    public function handle(string $businessAccountId, #[SensitiveParameter] ?string $token, #[SensitiveParameter] ?string $appSecret): void
    {
        $businessAccountId = trim($businessAccountId);

        if (preg_match('/^[0-9]{1,40}$/D', $businessAccountId) !== 1) {
            throw new WhatsappActionNotAllowed(self::INVALID_ACCOUNT);
        }

        $token = trim($token ?? '');
        $appSecret = trim($appSecret ?? '');

        DB::transaction(function () use ($businessAccountId, $token, $appSecret): void {
            TenantSettings::setWhatsappBusinessAccountId($businessAccountId);

            if ($token !== '') {
                TenantSettings::setWhatsappToken($token);
            }

            if ($appSecret !== '') {
                TenantSettings::setWhatsappAppSecret($appSecret);
            }
        });
    }
}
