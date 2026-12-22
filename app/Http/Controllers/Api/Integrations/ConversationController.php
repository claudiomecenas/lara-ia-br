<?php

namespace App\Http\Controllers\Api\Integrations;

use App\Actions\Atendimento\CloseConversationByAi;
use App\Actions\Atendimento\HandOffFromAi;
use App\Actions\Atendimento\RecordAiMessage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Integrations\AiMessageRequest;
use App\Http\Requests\Api\Integrations\CloseByAiRequest;
use App\Http\Requests\Api\Integrations\HandoffRequest;
use App\Http\Resources\Integrations\ConversationStateResource;
use App\Http\Resources\Integrations\MessageResource;
use App\Models\Conversation;
use App\Support\Ai\AiSettings;
use App\Support\AiMessageBudget;
use Illuminate\Http\JsonResponse;

/**
 * Conversation endpoints the n8n calls: state and history, the AI's replies and the handoff.
 */
class ConversationController extends Controller
{
    public function show(int $conversation): JsonResponse
    {
        return response()->json(ConversationStateResource::withHistory($this->find($conversation))->resolve());
    }

    public function storeAiMessage(AiMessageRequest $request, int $conversation, RecordAiMessage $recordAiMessage): JsonResponse
    {
        $conversation = $this->find($conversation);
        $message = $recordAiMessage->handle($conversation, $request->body(), $this->aiName(), $request->wamid(), $request->context());

        return response()->json([
            'message' => MessageResource::make($message)->resolve(),
            'ai_messages' => AiMessageBudget::for($conversation),
        ], $message->wasRecentlyCreated ? 201 : 200);
    }

    public function handoff(HandoffRequest $request, int $conversation, HandOffFromAi $handOffFromAi): JsonResponse
    {
        $conversation = $this->find($conversation);
        $handOffFromAi->handle($conversation, $request->summary(), $this->aiName());

        return response()->json(ConversationStateResource::state($conversation->refresh())->resolve());
    }

    public function close(CloseByAiRequest $request, int $conversation, CloseConversationByAi $closeConversationByAi): JsonResponse
    {
        $conversation = $this->find($conversation);
        $closeConversationByAi->handle($conversation, $request->reason(), $request->summary(), $this->aiName());

        return response()->json(ConversationStateResource::state($conversation->refresh())->resolve());
    }

    /**
     * Resolves by hand instead of route binding: the n8n also talks to simulated conversations,
     * which the global scope hides from the panel.
     */
    private function find(int $id): Conversation
    {
        return Conversation::withSimulations()->findOrFail($id);
    }

    private function aiName(): string
    {
        return AiSettings::name();
    }
}
