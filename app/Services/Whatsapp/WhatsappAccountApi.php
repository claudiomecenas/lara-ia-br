<?php

namespace App\Services\Whatsapp;

use App\Support\TenantSettings;

/**
 * Reads of the WhatsApp account of the company at Meta: its numbers and its message templates. Only reads:
 * nothing is created or changed at Meta, and no table of the company is touched here.
 */
interface WhatsappAccountApi
{
    /** Name of the field of the account, as the settings screen shows it. */
    public const string FIELD_ACCOUNT = TenantSettings::WHATSAPP_BUSINESS_ACCOUNT_ID_LABEL;

    /** Name of the field of the token, as the settings screen shows it. */
    public const string FIELD_TOKEN = TenantSettings::WHATSAPP_ACCESS_TOKEN_LABEL;

    /**
     * What is missing before Meta can be called, by the names the settings screen shows; empty when nothing is.
     *
     * @return list<string>
     */
    public function missing(): array;

    /**
     * The numbers of the account.
     *
     * @return list<MetaPhoneNumber>
     *
     * @throws WhatsappAccountUnavailable when something is missing or Meta refuses or fails
     */
    public function phoneNumbers(): array;

    /**
     * The message templates of the account, in every status.
     *
     * @return list<MetaTemplate>
     *
     * @throws WhatsappAccountUnavailable when something is missing or Meta refuses or fails
     */
    public function messageTemplates(): array;
}
