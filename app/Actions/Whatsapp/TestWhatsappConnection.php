<?php

namespace App\Actions\Whatsapp;

use App\Enums\WhatsappAccountFailure;
use App\Services\Whatsapp\MetaPhoneNumber;
use App\Services\Whatsapp\WhatsappAccountApi;
use App\Services\Whatsapp\WhatsappAccountUnavailable;
use App\Support\PhoneNormalizer;
use App\Support\WhatsappConnectionReport;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tests the WhatsApp credentials of the started company against Meta: whether the token works, whether it sees
 * the account and which numbers the account has. Without the token or the account, Meta is not called and the
 * report names what is missing. It only reads: nothing is written to the numbers of the company nor to the
 * central table, and it never throws to whoever calls it. Who may call it is decided by the policy, in the page.
 */
class TestWhatsappConnection
{
    public function __construct(private WhatsappAccountApi $account) {}

    public function handle(): WhatsappConnectionReport
    {
        $missing = $this->account->missing();

        if ($missing !== []) {
            return new WhatsappConnectionReport(
                successful: false,
                message: 'Falta preencher em Configurações → WhatsApp: '.implode(' e ', $missing).'. A Meta não foi chamada.',
                missing: $missing,
            );
        }

        try {
            $numbers = $this->account->phoneNumbers();
        } catch (WhatsappAccountUnavailable $e) {
            return $this->failed($e->reason, $e->getMessage());
        } catch (Throwable $e) {
            Log::warning('Testar conexão com a Meta falhou de forma inesperada', ['exception' => $e::class]);

            return $this->failed(WhatsappAccountFailure::Other, WhatsappAccountFailure::Other->message());
        }

        return new WhatsappConnectionReport(
            successful: true,
            message: $numbers === []
                ? 'O token de acesso vale e a conta do WhatsApp foi encontrada, mas ela ainda não tem nenhum número.'
                : 'O token de acesso vale e a conta do WhatsApp foi encontrada. Números da conta:',
            numbers: array_map(fn (MetaPhoneNumber $number): array => [
                'phone' => PhoneNormalizer::format(PhoneNormalizer::key($number->displayPhoneNumber)) ?? $number->displayPhoneNumber,
                'id' => $number->id,
            ], $numbers),
        );
    }

    /**
     * @param  string  $message  the reason in Portuguese, with the text of Meta when it gave one, never the token
     */
    private function failed(WhatsappAccountFailure $reason, string $message): WhatsappConnectionReport
    {
        return new WhatsappConnectionReport(successful: false, message: $message, failure: $reason);
    }
}
