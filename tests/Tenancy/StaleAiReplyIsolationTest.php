<?php

use App\Jobs\DeliverWhatsappMessage;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\Tenant;
use Illuminate\Support\Facades\Queue;

/**
 * Opens a conversation with the AI in the company, with the given number of messages of the lead.
 *
 * @return array{conversation: int, messages: list<int>, key: string}
 */
function leadWroteTimes(Tenant $tenant, int $times): array
{
    return inTenant($tenant, function () use ($times): array {
        $conversation = Conversation::factory()->for(Stage::factory()->handledByAi()->create())->create();

        return [
            'conversation' => $conversation->id,
            'messages' => Message::factory()->count($times)->for($conversation)->create()->pluck('id')->all(),
            'key' => aiAccessKeyFor($conversation),
        ];
    });
}

it('judges a stale reply only by the messages of the lead in the same company', function (string $one, string $other) {
    Queue::fake();
    $current = leadWroteTimes($this->{$one}, 1);
    $newer = leadWroteTimes($this->{$other}, 2);

    expect($newer['conversation'])->toBe($current['conversation'])
        ->and($newer['messages'][0])->toBe($current['messages'][0]);

    $path = "/api/integrations/conversations/{$current['conversation']}/ai-messages";
    $body = ['body' => 'Olá! Sou a IA.', 'message_id' => $current['messages'][0]];

    $this->postJson(tenantUrl($this->{$one}, $path), $body, ['X-Ai-Access-Key' => $current['key']])->assertCreated();
    $this->postJson(tenantUrl($this->{$other}, $path), $body, ['X-Ai-Access-Key' => $newer['key']])
        ->assertStatus(409)
        ->assertJsonPath('reason', 'stale_reply');

    Queue::assertPushed(DeliverWhatsappMessage::class, 1);
})->with([
    'a newer message in b does not refuse the reply of a' => ['a', 'b'],
    'a newer message in a does not refuse the reply of b' => ['b', 'a'],
]);
