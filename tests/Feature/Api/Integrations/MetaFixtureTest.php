<?php

use App\Enums\MessageKind;
use App\Jobs\ProcessInboundMedia;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use Illuminate\Support\Facades\Queue;

it('processes a real-shaped Meta webhook with every message type', function () {
    Queue::fake();
    config(['services.n8n.secret' => 'segredo-n8n']);
    Stage::factory()->handledByAi()->create(['name' => 'SDR']);
    $value = json_decode((string) file_get_contents(base_path('tests/Fixtures/meta/inbound-mixed.json')), true);

    $response = $this->postJson('/api/integrations/whatsapp/inbound', $value, integrationHeaders())->assertOk();

    expect(collect($response->json('results'))->pluck('status')->all())->toBe(['recorded', 'recorded', 'recorded', 'recorded', 'recorded', 'ignored', 'recorded'])
        ->and(Conversation::query()->count())->toBe(1)
        ->and(Message::query()->whereNotNull('wamid')->orderBy('id')->pluck('kind')->map(fn (MessageKind $kind): string => $kind->value)->all())
        ->toBe(['text', 'audio', 'image', 'document', 'location', 'sticker'])
        ->and(Message::query()->where('wamid', 'wamid.demo.location')->value('body'))->toBe('Localização: Hotel Moema, Rua das Acácias Imaginárias, 100 (-23.6273, -46.6566)')
        ->and(Conversation::query()->firstOrFail()->contact->name)->toBe('Mariana')
        ->and($response->json('results.6.history'))->toHaveCount(6);
    Queue::assertPushed(ProcessInboundMedia::class, 3);
});
