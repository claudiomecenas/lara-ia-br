<?php

namespace App\Actions\Whatsapp;

use App\Enums\WhatsappAccountFailure;
use App\Services\Whatsapp\WhatsappAccountApi;
use App\Services\Whatsapp\WhatsappAccountUnavailable;
use Closure;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * A read of the WhatsApp account at Meta for "Buscar da Meta": without the token or the account Meta is not
 * called, and every failure becomes `WhatsappActionNotAllowed` with the reason in Portuguese, never the token.
 */
trait ReadsWhatsappAccount
{
    /**
     * @template T
     *
     * @param  Closure(WhatsappAccountApi): T  $read
     * @return T
     *
     * @throws WhatsappActionNotAllowed
     */
    private function readAccount(WhatsappAccountApi $account, Closure $read): mixed
    {
        $missing = $account->missing();

        if ($missing !== []) {
            throw new WhatsappActionNotAllowed('Falta preencher em Configurações → WhatsApp: '.implode(' e ', $missing).'. A Meta não foi chamada.');
        }

        try {
            return $read($account);
        } catch (WhatsappAccountUnavailable $e) {
            throw new WhatsappActionNotAllowed($e->getMessage());
        } catch (Throwable $e) {
            Log::warning('Buscar da Meta falhou de forma inesperada', ['exception' => $e::class]);

            throw new WhatsappActionNotAllowed(WhatsappAccountFailure::Other->message());
        }
    }
}
