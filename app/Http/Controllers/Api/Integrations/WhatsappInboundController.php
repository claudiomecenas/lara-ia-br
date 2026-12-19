<?php

namespace App\Http\Controllers\Api\Integrations;

use App\Actions\Atendimento\ReceiveWhatsappMessage;
use App\Actions\Atendimento\RecordWhatsappStatuses;
use App\Enums\InboundStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Integrations\WhatsappInboundRequest;
use App\Http\Resources\Integrations\ConversationStateResource;
use App\Http\Resources\Integrations\MessageResource;
use App\Support\InboundResult;
use App\Support\InboundWhatsappMessage;
use Illuminate\Http\JsonResponse;

/**
 * Entry point of the Meta webhook forwarded by the n8n. Each message is processed on its own
 * and answered with the conversation state; with the AI, the whole history goes along.
 * Delivery statuses of the messages the panel sent are applied from the same event.
 */
class WhatsappInboundController extends Controller
{
    public function __invoke(WhatsappInboundRequest $request, ReceiveWhatsappMessage $receive, RecordWhatsappStatuses $recordStatuses): JsonResponse
    {
        $contacts = $request->inboundContacts();
        $results = [];

        foreach ($request->inboundMessages() as $item) {
            $results[] = $this->serialize($receive->handle(InboundWhatsappMessage::fromMeta($item, $contacts), $request->phoneNumberId()));
        }

        return response()->json([
            'results' => $results,
            'statuses_applied' => $recordStatuses->handle($request->deliveryStatuses()),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(InboundResult $result): array
    {
        $data = ['wamid' => $result->wamid, 'status' => $result->status->value];

        if ($result->status === InboundStatus::Invalid) {
            return [...$data, 'error' => $result->error];
        }

        if ($result->message === null || $result->conversation === null) {
            return $data;
        }

        $conversation = $result->conversation;
        $state = $conversation->isOpen() && $conversation->isHandledByAi()
            ? ConversationStateResource::withHistory($conversation)
            : ConversationStateResource::state($conversation);

        return [...$data, ...$state->resolve(), 'message' => MessageResource::make($result->message)->resolve()];
    }
}
