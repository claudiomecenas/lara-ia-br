<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Mail\RefusedWhatsappNumberMail;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * A message refused for arriving by a number the panel does not know is not stored: if the id
 * was mistyped in the registry, real leads are being lost. Logs every refusal and e-mails who
 * has the level of Administrador or more, once per number in each window. Never throws.
 */
class RefusedWhatsappNumberAlerter
{
    public const int EVERY_MINUTES = 60;

    public function report(string $phoneNumberId): void
    {
        Log::warning('Mensagem do WhatsApp recusada: número não cadastrado ou inativo', ['phone_number_id' => $phoneNumberId]);

        try {
            if (! Cache::add("whatsapp-refused-number:{$phoneNumberId}", true, now()->addMinutes(self::EVERY_MINUTES))) {
                return;
            }

            $recipients = User::query()
                ->whereHas('roles', fn ($query) => $query->where('level', '>=', UserRole::Administrator->level()))
                ->get();

            if ($recipients->isNotEmpty()) {
                Mail::to($recipients)->queue(new RefusedWhatsappNumberMail($phoneNumberId));
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
