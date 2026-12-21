<?php

namespace App\Http\Controllers\Webhooks;

use App\Actions\Whatsapp\ConfirmMetaWebhookSubscription;
use App\Actions\Whatsapp\HandleMetaWebhook;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The webhook Meta calls on the host of each company (CT-01, CT-02). A thin shell: the rules live in the Actions of
 * `app/Actions/Whatsapp/`.
 */
class MetaWhatsappWebhookController extends Controller
{
    /**
     * Meta confirms the address when the webhook is saved in the application of the company. PHP turns the dots
     * of `hub.mode`, `hub.verify_token` and `hub.challenge` into underscores.
     */
    public function verify(Request $request, ConfirmMetaWebhookSubscription $confirm): Response
    {
        if (! $confirm->handle($this->queryText($request, 'hub_mode'), $this->queryText($request, 'hub_verify_token'))) {
            return response('', 403);
        }

        return response((string) $this->queryText($request, 'hub_challenge'), 200, ['Content-Type' => 'text/plain']);
    }

    /**
     * The signed events of the WhatsApp of the company. The signature was checked by `VerifyMetaSignature`; the raw
     * body goes as it is to the Action, and Meta gets nothing it needs to read. When an item failed for an unexpected
     * reason the answer is 500 with an empty body, so Meta delivers the batch again (RF-22).
     */
    public function receive(Request $request, HandleMetaWebhook $handle): Response
    {
        $outcome = $handle->handle($request->getContent());

        return response('', $outcome->failed ? 500 : 200);
    }

    private function queryText(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) ? $value : null;
    }
}
