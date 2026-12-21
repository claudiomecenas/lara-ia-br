<?php

namespace App\Actions\Whatsapp;

use App\Models\WhatsappNumber;
use App\Services\Whatsapp\MetaPhoneNumber;
use App\Services\Whatsapp\WhatsappAccountApi;
use App\Support\PhoneNormalizer;

/**
 * "Buscar da Meta" in Números do WhatsApp: the numbers of the account of the started company at Meta, each with
 * the mark that says whether it can be registered here. Only reads: nothing is written at Meta nor in the company.
 */
class ListMetaPhoneNumbers
{
    use ReadsWhatsappAccount;

    public const string REGISTRABLE = 'registrable';

    public const string REGISTERED = 'registered';

    public const string NOT_REGISTRABLE = 'not_registrable';

    public const string ALREADY_REGISTERED = 'Já cadastrado nesta empresa.';

    public const string UNKNOWN_PHONE = 'O telefone que a Meta mostra não foi reconhecido.';

    public function __construct(private WhatsappAccountApi $account) {}

    /**
     * @return list<array{id: string, phone: string|null, formatted_phone: string, mark: string, reason: string|null}>
     *
     * @throws WhatsappActionNotAllowed without the token or the account (Meta is not called), or when Meta fails
     */
    public function handle(): array
    {
        $numbers = $this->readAccount($this->account, fn (WhatsappAccountApi $account): array => $account->phoneNumbers());

        $registeredIds = WhatsappNumber::query()->pluck('phone_number_id')->all();
        $registeredPhones = WhatsappNumber::query()->pluck('phone')->all();

        return array_map(function (MetaPhoneNumber $number) use ($registeredIds, $registeredPhones): array {
            $phone = PhoneNormalizer::key($number->displayPhoneNumber);
            [$mark, $reason] = match (true) {
                in_array($number->id, $registeredIds, true) || ($phone !== null && in_array($phone, $registeredPhones, true)) => [self::REGISTERED, self::ALREADY_REGISTERED],
                $phone === null => [self::NOT_REGISTRABLE, self::UNKNOWN_PHONE],
                preg_match('/^\d{1,40}$/D', $number->id) !== 1 => [self::NOT_REGISTRABLE, RegisterWhatsappNumber::INVALID_ID],
                default => [self::REGISTRABLE, null],
            };

            return [
                'id' => $number->id,
                'phone' => $phone,
                'formatted_phone' => PhoneNormalizer::format($phone) ?? $number->displayPhoneNumber,
                'mark' => $mark,
                'reason' => $reason,
            ];
        }, $numbers);
    }
}
