<?php

use App\Models\AiUsage;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\Tenant;
use App\Support\Ai\AiUsageMeter;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Queue::fake();
});

/**
 * Opens a conversation with the AI in the company, with one message of the lead.
 *
 * @return array{conversation: int, message: int, key: string}
 */
function conversationToCount(Tenant $tenant, bool $simulation = false): array
{
    return inTenant($tenant, function () use ($simulation): array {
        $stage = Stage::query()->where('handled_by_ai', true)->first() ?? Stage::factory()->handledByAi()->create();
        $factory = Conversation::factory()->for($stage);
        $conversation = ($simulation ? $factory->simulation() : $factory)->create();

        return [
            'conversation' => $conversation->id,
            'message' => Message::factory()->for($conversation)->create()->id,
            'key' => aiAccessKeyFor($conversation),
        ];
    });
}

/**
 * Posts a reply of the AI the way the n8n does.
 *
 * @param  array{conversation: int, message: int, key: string}  $lead
 * @param  array<string, mixed>  $extra
 */
function postAiReply(Tenant $tenant, array $lead, array $extra = []): TestResponse
{
    return test()->postJson(
        tenantUrl($tenant, "/api/integrations/conversations/{$lead['conversation']}/ai-messages"),
        ['body' => 'Olá! Sou a IA.', 'message_id' => $lead['message'], ...$extra],
        ['X-Ai-Access-Key' => $lead['key']],
    );
}

it('adds the replies of a to the usage of a, tokens included, and nothing to b', function () {
    postAiReply($this->a, conversationToCount($this->a), ['input_tokens' => 100, 'output_tokens' => 20])->assertCreated();
    postAiReply($this->a, conversationToCount($this->a), ['input_tokens' => 50, 'output_tokens' => 5])->assertCreated();

    $usage = AiUsage::query()->sole();

    expect($usage->tenant_id)->toBe('a')
        ->and($usage->messages)->toBe(2)
        ->and($usage->input_tokens)->toBe(150)
        ->and($usage->output_tokens)->toBe(25)
        ->and(inTenant($this->a, fn (): int => AiUsageMeter::current()->messages))->toBe(2)
        ->and(inTenant($this->b, fn (): int => AiUsageMeter::current()->messages))->toBe(0);
});

it('counts a reply that brings no tokens, and one of the simulator', function () {
    postAiReply($this->a, conversationToCount($this->a))->assertCreated();
    postAiReply($this->a, conversationToCount($this->a, simulation: true), ['input_tokens' => 7])->assertCreated();

    $usage = AiUsage::query()->sole();

    expect($usage->messages)->toBe(2)
        ->and($usage->input_tokens)->toBe(7)
        ->and($usage->output_tokens)->toBe(0);
});

it('does not count a repetition by the same key', function () {
    $lead = conversationToCount($this->a);

    postAiReply($this->a, $lead, ['input_tokens' => 100])->assertCreated();
    postAiReply($this->a, $lead, ['input_tokens' => 100, 'body' => 'Outra resposta.'])->assertOk();

    expect(AiUsage::query()->sole()->only(['messages', 'input_tokens']))->toBe(['messages' => 1, 'input_tokens' => 100]);
});

it('does not count a repetition by the same wamid', function () {
    $lead = conversationToCount($this->a);
    $again = [...$lead, 'key' => inTenant($this->a, fn (): string => aiAccessKeyFor(Conversation::query()->findOrFail($lead['conversation'])))];

    postAiReply($this->a, $lead, ['wamid' => 'wamid.igual'])->assertCreated();
    postAiReply($this->a, $again, ['wamid' => 'wamid.igual'])->assertOk();

    expect(AiUsage::query()->sole()->messages)->toBe(1);
});

it('does not count a refused reply', function () {
    $lead = conversationToCount($this->a);
    inTenant($this->a, fn () => Message::factory()->for(Conversation::query()->findOrFail($lead['conversation']))->create());

    postAiReply($this->a, $lead)->assertStatus(409)->assertJsonPath('reason', 'stale_reply');

    expect(AiUsage::query()->count())->toBe(0);
});

it('answers the n8n and sends the reply even when the usage cannot be counted', function () {
    $lead = conversationToCount($this->a);
    failCentralStatement('insert into ai_usages');

    postAiReply($this->a, $lead)->assertCreated();

    expect(inTenant($this->a, fn (): int => Message::query()->where('type', 'ai')->count()))->toBe(1);
});

it('keeps the cap of a away from b', function () {
    setAiCap($this->a, 50);

    expect(inTenant($this->a, fn (): int => AiUsageMeter::current()->cap))->toBe(50)
        ->and(inTenant($this->b, fn (): int => AiUsageMeter::current()->cap))->toBe((int) config('services.ai_usage.default_monthly_cap'));
});
