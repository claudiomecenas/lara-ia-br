<?php

namespace App\Actions\Whatsapp;

use App\Models\WhatsappNumber;
use App\Support\WhatsappNumberRegistry;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Changes a WhatsApp number of the started company. When its id at Meta changes, the new id is claimed and
 * the old one freed in the central table, both before the number of the company is written and inside the same
 * central transaction (a failure of either write leaves both as they were). Changing anything else, including
 * deactivating the number, does not touch the central table: an inactive number keeps its id.
 */
class UpdateWhatsappNumber
{
    /**
     * @param  array<string, mixed>  $data  any of label, phone, phone_number_id, is_active, is_default
     *
     * @throws WhatsappActionNotAllowed when the new id is not made of digits, or another company owns it
     */
    public function handle(WhatsappNumber $number, array $data): WhatsappNumber
    {
        $data = Arr::only($data, RegisterWhatsappNumber::FIELDS);

        if (array_key_exists('phone_number_id', $data)) {
            $data['phone_number_id'] = RegisterWhatsappNumber::validId($data['phone_number_id']);
        }

        $oldId = WhatsappNumber::query()->whereKey($number->id)->value('phone_number_id');
        $newId = $data['phone_number_id'] ?? $oldId;

        $write = fn (): WhatsappNumber => DB::transaction(function () use ($number, $data): WhatsappNumber {
            $locked = WhatsappNumber::query()->lockForUpdate()->findOrFail($number->id);
            $locked->update($data);

            return $locked;
        });

        if (! is_string($oldId) || $newId === $oldId) {
            $updated = $write();
        } else {
            $updated = WhatsappNumberRegistry::connection()->transaction(function () use ($write, $oldId, $newId): WhatsappNumber {
                WhatsappNumberRegistry::claim($newId);
                WhatsappNumberRegistry::release($oldId);

                return $write();
            });
        }

        $number->setRawAttributes($updated->getAttributes(), true);

        return $updated;
    }
}
