<?php

namespace App\Services\N8n;

use App\Support\Ai\AiAccessKeys;
use App\Support\TenantUrl;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Calls the n8n webhook with the platform secret (one for every company) and the address of the company the
 * call is made in. The API secret of a company is never sent to the n8n: each call carries its own access key,
 * short-lived and tied to the conversation.
 */
final class HttpN8nClient implements N8nClient
{
    public const string SECRET_HEADER = 'X-Platform-Secret';

    public function __construct(
        private readonly string $webhookUrl,
        private readonly string $platformSecret,
        private readonly int $timeout,
    ) {}

    public function isConfigured(): bool
    {
        return true;
    }

    public function triggerSimulation(int $conversationId, int $messageId): void
    {
        $this->post($conversationId, $messageId);
    }

    public function triggerReply(int $conversationId, int $messageId): void
    {
        $this->post($conversationId, $messageId);
    }

    /**
     * The address of the company is read and the access key is issued at the time of the call: the client may
     * outlive the company it was resolved in (worker, schedule), and a new try never reuses a key. The key goes
     * only in the body, so no exception may carry what was sent.
     */
    private function post(int $conversationId, int $messageId): void
    {
        $payload = [
            'conversation_id' => $conversationId,
            'message_id' => $messageId,
            'company_url' => TenantUrl::base(),
            AiAccessKeys::BODY_FIELD => AiAccessKeys::issue($conversationId),
        ];

        try {
            $response = Http::withHeaders([self::SECRET_HEADER => $this->platformSecret])
                ->acceptJson()
                ->asJson()
                ->timeout($this->timeout)
                ->post($this->webhookUrl, $payload);
        } catch (ConnectionException $e) {
            throw new N8nUnavailable('n8n inacessível: '.$e->getMessage(), $e);
        }

        if (! $response->successful()) {
            throw new N8nUnavailable('n8n respondeu HTTP '.$response->status());
        }
    }
}
