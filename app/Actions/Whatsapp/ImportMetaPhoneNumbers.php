<?php

namespace App\Actions\Whatsapp;

use App\Models\WhatsappNumber;

/**
 * "Buscar da Meta" in Números do WhatsApp: registers the chosen numbers of the account. It reads Meta again and
 * ignores an id that did not come from it and a number already registered or not registrable; each one left is
 * registered by `RegisterWhatsappNumber`, named by its formatted phone, the first of the company as the default.
 * Only reads Meta: nothing is written there.
 */
class ImportMetaPhoneNumbers
{
    public function __construct(private ListMetaPhoneNumbers $list, private RegisterWhatsappNumber $register) {}

    /**
     * @param  array<int|string, mixed>  $phoneNumberIds  ids at Meta of the chosen numbers
     * @return int how many numbers were created
     *
     * @throws WhatsappActionNotAllowed as `ListMetaPhoneNumbers` does, or with `WhatsappNumberRegistry::TAKEN` when
     *                                  another company owns a chosen id: that one and the ones after it are not created
     */
    public function handle(array $phoneNumberIds): int
    {
        $chosen = array_map(fn (mixed $id): string => is_scalar($id) ? (string) $id : '', $phoneNumberIds);
        $created = 0;

        foreach ($this->list->handle() as $number) {
            if ($number['mark'] !== ListMetaPhoneNumbers::REGISTRABLE || $number['phone'] === null || ! in_array($number['id'], $chosen, true)) {
                continue;
            }

            $this->register->handle([
                'label' => $number['formatted_phone'],
                'phone' => $number['phone'],
                'phone_number_id' => $number['id'],
                'is_active' => true,
                'is_default' => WhatsappNumber::default() === null,
            ]);

            $created++;
        }

        return $created;
    }
}
