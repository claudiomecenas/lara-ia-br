<?php

use App\Models\Conversation;
use App\Models\Stage;
use App\Models\Tenant;

/**
 * Prepares a company with the stages of the AI, ATENDIMENTO and FOLLOW UP and a conversation with the AI.
 *
 * @return array{path: string, key: string, conversation: int, followUp: int}
 */
function companyReadyToHandOff(Tenant $tenant): array
{
    return inTenant($tenant, function (): array {
        $sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
        Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1, 'receives_ai_handoff' => true]);
        $followUp = Stage::factory()->create(['name' => 'FOLLOW UP', 'position' => 2]);
        $conversation = Conversation::factory()->for($sdr)->create();

        return [
            'path' => "/api/integrations/conversations/{$conversation->id}/handoff",
            'key' => aiAccessKeyFor($conversation),
            'conversation' => $conversation->id,
            'followUp' => $followUp->id,
        ];
    });
}

test('the destination stage chosen in a changes only the handoff of a', function () {
    $a = companyReadyToHandOff($this->a);
    $b = companyReadyToHandOff($this->b);
    inTenant($this->a, fn () => useAiConfiguration(['handoffStageId' => $a['followUp']]));

    foreach ([[$this->a, $a, 'FOLLOW UP'], [$this->b, $b, 'ATENDIMENTO']] as [$tenant, $company, $stage]) {
        $this->postJson(tenantUrl($tenant, $company['path']), ['summary' => 'Resumo'], ['X-Ai-Access-Key' => $company['key']])
            ->assertOk()
            ->assertJsonPath('conversation.stage', $stage);

        expect(inTenant($tenant, fn (): string => Conversation::query()->findOrFail($company['conversation'])->stageLabel()))->toBe($stage);
    }
});
