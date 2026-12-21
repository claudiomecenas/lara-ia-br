<?php

namespace App\Actions\Whatsapp;

use App\Models\WhatsappNumber;
use App\Support\WhatsappNumberRegistry;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a WhatsApp number of the started company and frees its id at Meta in the central table, so another
 * company may register it. A number something still points at (conversations or templates) is refused: it is
 * deactivated instead. The central row is freed first, inside a central transaction that is undone when the
 * delete in the company fails.
 */
class DeleteWhatsappNumber
{
    public const string IN_USE = 'Desative o número em vez de excluí-lo: há conversas ou mensagens de retomada ligadas a ele.';

    /**
     * @throws WhatsappActionNotAllowed when the number is in use; nothing is deleted
     */
    public function handle(WhatsappNumber $number): void
    {
        WhatsappNumberRegistry::connection()->transaction(function () use ($number): void {
            DB::transaction(function () use ($number): void {
                $locked = WhatsappNumber::query()->lockForUpdate()->findOrFail($number->id);

                if ($locked->isInUse()) {
                    throw new WhatsappActionNotAllowed(self::IN_USE);
                }

                WhatsappNumberRegistry::release($locked->phone_number_id);

                $locked->delete();
            });
        });
    }
}
