<?php

namespace App\Actions\Whatsapp;

use App\Models\WhatsappNumber;
use App\Support\WhatsappNumberRegistry;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Registers a WhatsApp number in the started company and records its id at Meta as owned by it.
 *
 * The central row is written first, inside a transaction of the central connection, and the number of the
 * company inside it: when the write of the company fails the central row is undone, and when the central one
 * fails the company is never written. An id another company owns is refused with
 * `WhatsappNumberRegistry::TAKEN`, decided by the unique index even when both register at the same time.
 */
class RegisterWhatsappNumber
{
    public const string INVALID_ID = 'O id do número tem só dígitos, até 40.';

    /**
     * The fields of the number a caller may give.
     *
     * @var list<string>
     */
    public const array FIELDS = ['label', 'phone', 'phone_number_id', 'is_active', 'is_default'];

    /**
     * @param  array<string, mixed>  $data  label, phone (any format: the model turns it canonical), phone_number_id, is_active, is_default
     *
     * @throws WhatsappActionNotAllowed when the id is not made of digits, or another company owns it
     */
    public function handle(array $data): WhatsappNumber
    {
        $data = Arr::only($data, self::FIELDS);
        $phoneNumberId = self::validId($data['phone_number_id'] ?? null);
        $data['phone_number_id'] = $phoneNumberId;

        return WhatsappNumberRegistry::connection()->transaction(function () use ($data, $phoneNumberId): WhatsappNumber {
            WhatsappNumberRegistry::claim($phoneNumberId);

            return DB::transaction(fn (): WhatsappNumber => WhatsappNumber::query()->create($data));
        });
    }

    /**
     * The id at Meta, refused unless it is made of 1 to 40 digits.
     *
     * @throws WhatsappActionNotAllowed
     */
    public static function validId(mixed $phoneNumberId): string
    {
        $phoneNumberId = is_string($phoneNumberId) ? trim($phoneNumberId) : '';

        if (preg_match('/^\d{1,40}$/D', $phoneNumberId) !== 1) {
            throw new WhatsappActionNotAllowed(self::INVALID_ID);
        }

        return $phoneNumberId;
    }
}
