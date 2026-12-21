<?php

use App\Enums\MessageType;
use App\Jobs\ProcessInboundMedia;
use App\Jobs\TriggerAiReply;
use App\Models\AiKnowledge;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\WhatsappNumber;
use App\Services\N8n\N8nClient;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeN8nClient;

beforeEach(function () {
    Queue::fake();
    useIntegrationSecret();
    $this->sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    $this->atendimento = Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
    $this->inbound = fn (array $value) => $this->postJson('/api/integrations/whatsapp/inbound', $value, integrationHeaders());
});

/**
 * @param  list<array<string, mixed>>  $messages
 * @return array<string, mixed>
 */
function metaValue(array $messages, ?string $profileName = 'Mariana', string $waId = '5511999990000'): array
{
    return [
        'messaging_product' => 'whatsapp',
        'metadata' => ['display_phone_number' => '5511999990001', 'phone_number_id' => '100000000000001'],
        'contacts' => $profileName === null ? [] : [['profile' => ['name' => $profileName], 'wa_id' => $waId]],
        'messages' => $messages,
    ];
}

/**
 * @return array<string, mixed>
 */
function textMessage(string $body, string $wamid = 'wamid.t1', string $from = '5511999990000'): array
{
    return ['from' => $from, 'id' => $wamid, 'timestamp' => '1760000000', 'type' => 'text', 'text' => ['body' => $body]];
}

it('records a first text message and answers with the ai state and history', function () {
    $response = ($this->inbound)(metaValue([textMessage('Oi, Zeta!')]))->assertOk();

    $conversation = Conversation::query()->firstOrFail();
    $message = Message::query()->where('wamid', 'wamid.t1')->firstOrFail();
    $response->assertJsonCount(1, 'results')
        ->assertJsonPath('results.0.wamid', 'wamid.t1')
        ->assertJsonPath('results.0.status', 'recorded')
        ->assertJsonPath('results.0.conversation', [
            'id' => $conversation->id, 'with_ai' => true, 'closed' => false, 'closing_reason' => null, 'stage' => 'SDR', 'returning' => false, 'is_simulation' => false, 'whatsapp' => null,
            'contact' => ['id' => $conversation->contact_id, 'name' => 'Mariana', 'phone' => '+5511999990000'],
        ])
        ->assertJsonPath('results.0.message.id', $message->id)
        ->assertJsonPath('results.0.message.kind', 'text')
        ->assertJsonPath('results.0.message.body', 'Oi, Zeta!')
        ->assertJsonPath('results.0.history.0.id', $message->id)
        ->assertJsonCount(1, 'results.0.history')
        ->assertJsonPath('results.0.previous', [])
        ->assertJsonPath('results.0.has_more_previous', false);
});

it('reuses the open conversation and returns the whole history including notes', function () {
    ($this->inbound)(metaValue([textMessage('Oi, Zeta!', 'wamid.t1')]));
    $conversation = Conversation::query()->firstOrFail();
    Message::factory()->for($conversation)->ai()->create(['body' => 'Olá! Sou a IA.']);
    Message::factory()->for($conversation)->note()->create(['body' => 'Nota da equipe']);

    $response = ($this->inbound)(metaValue([textMessage('Quero um orçamento', 'wamid.t2')]))->assertOk();

    expect(Conversation::query()->count())->toBe(1)
        ->and(collect($response->json('results.0.history'))->pluck('body')->all())->toBe(['Oi, Zeta!', 'Olá! Sou a IA.', 'Nota da equipe', 'Quero um orçamento'])
        ->and($response->json('results.0.conversation.id'))->toBe($conversation->id);
});

it('opens a new conversation for a returning contact and returns the previous ones', function () {
    $contact = Contact::factory()->create(['name' => 'Mariana', 'phone' => '+5511999990000']);
    $older = Conversation::factory()->for($contact)->closed()->openedAt(now()->subDays(60))->create(['summary' => 'Resumo três']);
    Conversation::factory()->for($contact)->closed()->openedAt(now()->subDays(40))->create(['summary' => 'Resumo dois']);
    $last = Conversation::factory()->for($contact)->closed()->openedAt(now()->subDays(20))->create(['summary' => 'Resumo um']);
    Message::factory()->for($last)->create(['body' => 'Da conversa anterior']);
    Conversation::factory()->for($contact)->closed()->openedAt(now()->subDays(80))->create(['summary' => 'Resumo quatro']);

    $response = ($this->inbound)(metaValue([textMessage('Voltei!')]))->assertOk();

    $response->assertJsonPath('results.0.conversation.returning', true)
        ->assertJsonPath('results.0.has_more_previous', true)
        ->assertJsonPath('results.0.previous.0.id', $last->id)
        ->assertJsonPath('results.0.previous.0.messages.0.body', 'Da conversa anterior')
        ->assertJsonPath('results.0.previous.2.id', $older->id);
    expect(collect($response->json('results.0.previous'))->pluck('summary')->all())->toBe(['Resumo um', 'Resumo dois', 'Resumo três'])
        ->and($response->json('results.0.previous.1'))->not->toHaveKey('messages')
        ->and(Conversation::query()->open()->where('contact_id', $contact->id)->count())->toBe(1)
        ->and($last->refresh()->isOpen())->toBeFalse();
});

it('omits the history when the conversation is with a human', function () {
    $contact = Contact::factory()->create(['phone' => '+5511999990000']);
    Conversation::factory()->for($contact)->for($this->atendimento)->create();

    $response = ($this->inbound)(metaValue([textMessage('Alguém aí?')]))->assertOk();

    $response->assertJsonPath('results.0.status', 'recorded')
        ->assertJsonPath('results.0.conversation.with_ai', false)
        ->assertJsonPath('results.0.conversation.stage', 'ATENDIMENTO')
        ->assertJsonPath('results.0.message.body', 'Alguém aí?');
    expect($response->json('results.0'))->not->toHaveKeys(['history', 'previous', 'has_more_previous', 'knowledge']);
    $response->assertJsonMissingPath('results.0.ai')->assertJsonMissingPath('results.0.'.'be'.'la');
});

it('answers a message to the ai with the knowledge in force', function () {
    AiKnowledge::factory()->create(['title' => 'Primavera Sound', 'keywords' => 'primavera', 'content' => 'Festival em Interlagos.']);
    AiKnowledge::factory()->testing()->create();

    ($this->inbound)(metaValue([textMessage('Quero ir no primavera')]))
        ->assertOk()
        ->assertJsonPath('results.0.knowledge', [['title' => 'Primavera Sound', 'keywords' => 'primavera', 'content' => 'Festival em Interlagos.']]);
});

it('answers a message to the ai with the ai block and without the old key', function () {
    config(['services.n8n.ai_name' => 'Assistente', 'services.ai.business_hours' => 'de segunda a sexta, das 9h às 18h']);

    $response = ($this->inbound)(metaValue([textMessage('Olá')]))->assertOk();

    expect(array_keys($response->json('results.0.ai')))->toBe(['name', 'google_reviews_url', 'business_hours']);
    $response->assertJsonPath('results.0.ai.name', 'Assistente')
        ->assertJsonPath('results.0.ai.business_hours', 'de segunda a sexta, das 9h às 18h')
        ->assertJsonMissingPath('results.0.'.'be'.'la');
});

it('answers duplicate for a repeated wamid, also inside the same payload', function () {
    ($this->inbound)(metaValue([textMessage('Oi', 'wamid.dup')]));

    $response = ($this->inbound)(metaValue([textMessage('Oi', 'wamid.dup'), textMessage('Oi', 'wamid.dup')]))->assertOk();

    $response->assertJsonPath('results.0.status', 'duplicate')
        ->assertJsonPath('results.1.status', 'duplicate')
        ->assertJsonPath('results.0.conversation.with_ai', true)
        ->assertJsonCount(1, 'results.0.history');
    expect(Message::query()->where('type', MessageType::Inbound)->count())->toBe(1);
});

it('ignores reactions and reports invalid phones without stopping the other items', function () {
    $response = ($this->inbound)(metaValue([
        ['from' => '5511999990000', 'id' => 'wamid.r1', 'type' => 'reaction', 'reaction' => ['message_id' => 'wamid.x', 'emoji' => '👍']],
        textMessage('Oi', 'wamid.bad', from: '123'),
        textMessage('Oi de novo', 'wamid.ok'),
    ]))->assertOk();

    expect($response->json('results.0'))->toBe(['wamid' => 'wamid.r1', 'status' => 'ignored'])
        ->and($response->json('results.1'))->toBe(['wamid' => 'wamid.bad', 'status' => 'invalid', 'error' => 'Telefone não reconhecido: 123'])
        ->and($response->json('results.2.status'))->toBe('recorded')
        ->and(Contact::query()->count())->toBe(1);
});

it('uses the profile name only when creating the contact', function () {
    Contact::factory()->create(['name' => 'Rafael', 'phone' => '+5511999990000']);
    ($this->inbound)(metaValue([textMessage('Oi', 'wamid.a')], profileName: 'Outro Nome'));
    ($this->inbound)(metaValue([textMessage('Oi', 'wamid.b', from: '5511888880000')], profileName: null));

    expect(Contact::query()->where('phone', '+5511999990000')->value('name'))->toBe('Rafael')
        ->and(Contact::query()->where('phone', '+5511888880000')->value('name'))->toBe('+55 (11) 88888-0000');
});

it('matches a wa_id without the ninth digit to the existing contact', function () {
    $contact = Contact::factory()->create(['phone' => '+5511987654321']);

    ($this->inbound)(metaValue([textMessage('Oi', 'wamid.n9', from: '551187654321')], waId: '551187654321'))->assertOk()
        ->assertJsonPath('results.0.conversation.contact.id', $contact->id);

    expect(Contact::query()->count())->toBe(1);
});

it('answers an empty list for an event without messages', function () {
    ($this->inbound)(['messaging_product' => 'whatsapp', 'statuses' => [['id' => 'wamid.s', 'status' => 'delivered']]])
        ->assertOk()
        ->assertExactJson(['results' => [], 'statuses_applied' => 0]);
});

it('records each media type and dispatches the download job only for media', function () {
    $response = ($this->inbound)(metaValue([
        ['from' => '5511999990000', 'id' => 'wamid.m1', 'type' => 'audio', 'audio' => ['id' => 'media-1', 'mime_type' => 'audio/ogg; codecs=opus']],
        ['from' => '5511999990000', 'id' => 'wamid.m2', 'type' => 'image', 'image' => ['id' => 'media-2', 'mime_type' => 'image/jpeg', 'caption' => 'Malas']],
        ['from' => '5511999990000', 'id' => 'wamid.m3', 'type' => 'document', 'document' => ['id' => 'media-3', 'mime_type' => 'application/pdf', 'filename' => 'voo.pdf']],
        ['from' => '5511999990000', 'id' => 'wamid.m4', 'type' => 'sticker', 'sticker' => ['id' => 'media-4', 'mime_type' => 'image/webp']],
        ['from' => '5511999990000', 'id' => 'wamid.m5', 'type' => 'location', 'location' => ['latitude' => -23.5, 'longitude' => -46.6, 'name' => 'Hotel']],
        ['from' => '5511999990000', 'id' => 'wamid.m6', 'type' => 'interactive', 'interactive' => ['type' => 'button_reply']],
    ]))->assertOk();

    expect(collect($response->json('results'))->pluck('message.kind')->all())->toBe(['audio', 'image', 'document', 'sticker', 'location', 'unsupported'])
        ->and(collect($response->json('results'))->pluck('message.body')->all())->toBe(['Transcrevendo…', 'Malas', 'voo.pdf', '[Figurinha]', 'Localização: Hotel (-23.5, -46.6)', '[Mensagem não suportada: interactive]'])
        ->and($response->json('results.0.message.media_id'))->toBe('media-1')
        ->and($response->json('results.0.history.0.media_id'))->toBe('media-1')
        ->and(Message::query()->where('wamid', 'wamid.m1')->firstOrFail()->meta)->toBe(['media_id' => 'media-1', 'mime' => 'audio/ogg', 'transcription' => 'pending']);
    Queue::assertPushed(ProcessInboundMedia::class, 3);
});

it('falls back to the human stage without an ai stage and refuses without any active stage', function () {
    $this->sdr->update(['is_active' => false]);
    ($this->inbound)(metaValue([textMessage('Oi', 'wamid.h')]))->assertOk()
        ->assertJsonPath('results.0.conversation.stage', 'ATENDIMENTO')
        ->assertJsonPath('results.0.conversation.with_ai', false);

    $this->atendimento->update(['is_active' => false]);
    ($this->inbound)(metaValue([textMessage('Oi', 'wamid.none', from: '5511888880000')]))
        ->assertStatus(409)
        ->assertJsonPath('message', 'Nenhuma etapa ativa para receber a conversa');
});

it('validates the shape of the payload', function () {
    ($this->inbound)(['messages' => 'texto'])->assertUnprocessable()->assertJsonValidationErrors(['messages']);
    ($this->inbound)(['messages' => [['type' => 'text']]])->assertUnprocessable()->assertJsonValidationErrors(['messages.0.id', 'messages.0.from']);
    ($this->inbound)(['contacts' => 'x'])->assertUnprocessable();
});

it('answers the result of a conversation with the ai without the contact snapshot', function () {
    $first = ($this->inbound)(metaValue([textMessage('Oi, Zeta!', 'wamid.t1')]))->assertOk();
    $second = ($this->inbound)(metaValue([textMessage('Quero um orçamento', 'wamid.t2')]))->assertOk();

    $snapshotKey = 'contact_'.'context';

    foreach ([$first, $second] as $response) {
        $response->assertJsonPath('results.0.status', 'recorded')
            ->assertJsonPath('results.0.conversation.with_ai', true)
            ->assertJsonMissingPath("results.0.{$snapshotKey}")
            ->assertJsonPath('results.0.previous', [])
            ->assertJsonPath('results.0.has_more_previous', false);
    }

    expect(Message::query()->whereIn('wamid', ['wamid.t1', 'wamid.t2'])->count())->toBe(2);
});

it('hands the receiving number of the webhook to the conversation', function () {
    $number = WhatsappNumber::factory()->default()->create(['phone_number_id' => '100000000000001']);

    ($this->inbound)(metaValue([['from' => '5511999990000', 'id' => 'wamid.numero1', 'type' => 'text', 'text' => ['body' => 'Oi']]]))
        ->assertOk()
        ->assertJsonPath('results.0.status', 'recorded');

    expect(Conversation::query()->firstOrFail()->whatsapp_number_id)->toBe($number->id);
});

it('answers invalid for a number that is not registered', function () {
    WhatsappNumber::factory()->default()->create(['phone_number_id' => '100000000000055']);

    ($this->inbound)(metaValue([['from' => '5511999990000', 'id' => 'wamid.numero2', 'type' => 'text', 'text' => ['body' => 'Oi']]]))
        ->assertOk()
        ->assertJsonPath('results.0.status', 'invalid')
        ->assertJsonPath('results.0.error', 'Número não cadastrado: 100000000000001');

    expect(Conversation::query()->count())->toBe(0);
});

it('applies the delivery statuses of an event that only brings statuses', function () {
    $message = Message::factory()->create(['type' => 'outbound', 'wamid' => 'wamid.equipe1', 'delivery_status' => 'sent']);

    ($this->inbound)([
        'messaging_product' => 'whatsapp',
        'metadata' => ['display_phone_number' => '5511999990001', 'phone_number_id' => '100000000000001'],
        'statuses' => [['id' => 'wamid.equipe1', 'status' => 'delivered', 'timestamp' => '1794322800', 'recipient_id' => '5511999990000']],
    ])
        ->assertOk()
        ->assertExactJson(['results' => [], 'statuses_applied' => 1]);

    expect($message->fresh()->delivery_status?->value)->toBe('delivered');
});

it('reports zero statuses applied along with the messages', function () {
    ($this->inbound)(metaValue([['from' => '5511999990000', 'id' => 'wamid.semstatus', 'type' => 'text', 'text' => ['body' => 'Oi']]]))
        ->assertOk()
        ->assertJsonPath('statuses_applied', 0)
        ->assertJsonCount(1, 'results');
});

it('records a message of a conversation with the AI without asking the n8n for a reply', function () {
    $n8n = new FakeN8nClient;
    app()->instance(N8nClient::class, $n8n);

    ($this->inbound)(metaValue([textMessage('Oi, quero um orçamento', 'wamid.sem-acionamento')]))
        ->assertOk()
        ->assertJsonPath('results.0.status', 'recorded')
        ->assertJsonPath('results.0.conversation.with_ai', true);

    expect($n8n->calls())->toBe([]);
    Queue::assertNotPushed(TriggerAiReply::class);
});
