<?php

namespace App\Services\N8n;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class HttpN8nClient implements N8nClient
{
    public function __construct(
        private readonly string $webhookUrl,
        private readonly string $secret,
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

    private function post(int $conversationId, int $messageId): void
    {
        try {
            $response = Http::withHeaders(['X-Integration-Secret' => $this->secret])
                ->acceptJson()
                ->asJson()
                ->timeout($this->timeout)
                ->post($this->webhookUrl, ['conversation_id' => $conversationId, 'message_id' => $messageId]);
        } catch (ConnectionException $e) {
            throw new N8nUnavailable('n8n inacessível: '.$e->getMessage(), $e);
        }

        if (! $response->successful()) {
            throw new N8nUnavailable('n8n respondeu HTTP '.$response->status());
        }
    }
}
