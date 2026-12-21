<?php

namespace Tests\Support;

use App\Services\N8n\N8nClient;
use App\Services\N8n\N8nUnavailable;

final class FakeN8nClient implements N8nClient
{
    /** @var array<int, array{conversation_id: int, message_id: int}> */
    private array $calls = [];

    private bool $failing = false;

    private int $failuresLeft = 0;

    public function failing(): self
    {
        $this->failing = true;

        return $this;
    }

    /**
     * Fails only the first given calls; the ones after them are accepted.
     */
    public function failingTimes(int $times): self
    {
        $this->failuresLeft = $times;

        return $this;
    }

    /** @return array<int, array{conversation_id: int, message_id: int}> */
    public function calls(): array
    {
        return $this->calls;
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function triggerSimulation(int $conversationId, int $messageId): void
    {
        $this->calls[] = ['conversation_id' => $conversationId, 'message_id' => $messageId];

        if ($this->failing) {
            throw new N8nUnavailable('n8n indisponível (fake)');
        }

        if ($this->failuresLeft > 0) {
            $this->failuresLeft--;

            throw new N8nUnavailable('n8n indisponível (fake)');
        }
    }

    public function triggerReply(int $conversationId, int $messageId): void
    {
        $this->triggerSimulation($conversationId, $messageId);
    }
}
