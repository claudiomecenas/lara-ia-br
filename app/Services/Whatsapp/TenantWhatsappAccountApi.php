<?php

namespace App\Services\Whatsapp;

use App\Support\TenantSettings;

/**
 * The account reads bound to the interface: it keeps no credential. Every call reads the token and the account
 * of the started company and hands the work to the Graph client built with them, or to the unconfigured one
 * when one of them is missing.
 */
final class TenantWhatsappAccountApi implements WhatsappAccountApi
{
    public function missing(): array
    {
        return $this->client()->missing();
    }

    public function phoneNumbers(): array
    {
        return $this->client()->phoneNumbers();
    }

    public function messageTemplates(): array
    {
        return $this->client()->messageTemplates();
    }

    /**
     * The fields the started company still has to fill in before Meta can be called.
     *
     * @return list<string>
     */
    public static function missingFields(): array
    {
        $missing = [];

        if (TenantSettings::whatsappBusinessAccountId() === null) {
            $missing[] = self::FIELD_ACCOUNT;
        }

        if (TenantSettings::whatsappToken() === null) {
            $missing[] = self::FIELD_TOKEN;
        }

        return $missing;
    }

    /**
     * The client for this one call, with the credentials the started company has right now.
     */
    private function client(): WhatsappAccountApi
    {
        $token = TenantSettings::whatsappToken();
        $businessAccountId = TenantSettings::whatsappBusinessAccountId();

        if ($token === null || $businessAccountId === null) {
            return new UnconfiguredWhatsappAccountApi(self::missingFields());
        }

        return new GraphWhatsappAccountApi($token, $businessAccountId, (string) config('services.whatsapp.graph_version'));
    }
}
