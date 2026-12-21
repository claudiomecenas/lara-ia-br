<?php

namespace App\Services\Whatsapp;

use App\Enums\WhatsappAccountFailure;

/**
 * Used while the started company lacks the token or the account: it says what is missing and never calls Meta.
 */
final class UnconfiguredWhatsappAccountApi implements WhatsappAccountApi
{
    /**
     * @param  list<string>  $missing  names of the missing fields, as the settings screen shows them
     */
    public function __construct(private array $missing) {}

    public function missing(): array
    {
        return $this->missing;
    }

    public function phoneNumbers(): array
    {
        throw $this->failure();
    }

    public function messageTemplates(): array
    {
        throw $this->failure();
    }

    private function failure(): WhatsappAccountUnavailable
    {
        return new WhatsappAccountUnavailable(WhatsappAccountFailure::Other, 'Falta preencher em Configurações → WhatsApp: '.implode(', ', $this->missing).'.');
    }
}
