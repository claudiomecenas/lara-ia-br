<?php

use App\Actions\Atendimento\AddConversationNote;
use App\Actions\Atendimento\MoveConversation;
use App\Actions\Atendimento\TakeOverFromAi;
use App\Actions\Atendimento\TransferConversation;
use App\Models\AiKnowledge;
use App\Models\ClosingReason;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Simulation;
use App\Models\Stage;
use App\Models\User;
use App\Models\WhatsappNumber;
use App\Support\Ai\AiConfiguration;
use App\Support\Ai\PromptBuilder;
use App\Support\TenantSettings;
use Carbon\CarbonImmutable;

beforeEach(function () {
    useIntegrationSecret();
    $this->sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    $this->atendimento = Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
    $this->contact = Contact::factory()->create(['name' => 'Mariana', 'phone' => '+5511999990000']);
    $this->noon = CarbonImmutable::parse('2026-10-15 12:00:00');
    $this->show = fn (Conversation $conversation) => $this->getJson("/api/integrations/conversations/{$conversation->id}", integrationHeaders());
});

function closedConversation(Contact $contact, CarbonImmutable $openedAt, string $reason, string $summary, string $body): Conversation
{
    $conversation = Conversation::factory()->for($contact)->closed()->openedAt($openedAt)->create([
        'closing_reason_id' => ClosingReason::factory()->create(['name' => $reason])->id,
        'summary' => $summary,
        'closed_at' => $openedAt->addHours(2),
    ]);
    Message::factory()->for($conversation)->create(['body' => $body]);
    Message::factory()->for($conversation)->event()->create(['body' => 'Conversa fechada']);

    return $conversation;
}

it('returns the state, the full history without events and the previous conversations', function () {
    closedConversation($this->contact, $this->noon->subDays(40), 'Sem resposta', 'Resumo quatro', 'Mensagem quatro');
    closedConversation($this->contact, $this->noon->subDays(30), 'Preço', 'Resumo três', 'Mensagem três');
    closedConversation($this->contact, $this->noon->subDays(20), 'Duplicado', 'Resumo dois', 'Mensagem dois');
    $last = closedConversation($this->contact, $this->noon->subDays(10), 'Contratou', 'Resumo um', 'Mensagem um');
    $current = Conversation::factory()->for($this->contact)->for($this->sdr)->openedAt($this->noon)->create();
    Message::factory()->for($current)->event()->create(['body' => 'Conversa aberta']);
    $inbound = Message::factory()->for($current)->create(['body' => 'Oi, Zeta!']);
    $ai = Message::factory()->for($current)->ai()->create(['body' => 'Olá! Sou a IA.']);
    $note = Message::factory()->for($current)->note()->create(['body' => 'Nota interna']);
    $audio = Message::factory()->for($current)->audio('media-9')->create();

    $response = ($this->show)($current)->assertOk();

    $response->assertJsonPath('conversation', [
        'id' => $current->id,
        'with_ai' => true,
        'closed' => false,
        'closing_reason' => null,
        'stage' => 'SDR',
        'returning' => true,
        'is_simulation' => false,
        'whatsapp' => null,
        'contact' => ['id' => $this->contact->id, 'name' => 'Mariana', 'phone' => '+5511999990000'],
    ]);
    expect($response->json('history'))->toHaveCount(4)
        ->and(collect($response->json('history'))->pluck('id')->all())->toBe([$inbound->id, $ai->id, $note->id, $audio->id])
        ->and(collect($response->json('history'))->pluck('type')->all())->toBe(['inbound', 'ai', 'note', 'inbound'])
        ->and($response->json('history.3'))->toMatchArray(['kind' => 'audio', 'body' => 'Transcrevendo…', 'media_id' => 'media-9'])
        ->and($response->json('history.0.created_at'))->toBe($inbound->created_at?->toIso8601String())
        ->and($response->json('has_more_previous'))->toBeTrue()
        ->and(collect($response->json('previous'))->pluck('summary')->all())->toBe(['Resumo um', 'Resumo dois', 'Resumo três'])
        ->and(collect($response->json('previous'))->pluck('reason')->all())->toBe(['Contratou', 'Duplicado', 'Preço'])
        ->and($response->json('previous.0.id'))->toBe($last->id)
        ->and($response->json('previous.0.opened_at'))->toBe($last->opened_at->toIso8601String())
        ->and($response->json('previous.0.closed_at'))->toBe($last->closed_at?->toIso8601String())
        ->and(collect($response->json('previous.0.messages'))->pluck('body')->all())->toBe(['Mensagem um'])
        ->and($response->json('previous.1'))->not->toHaveKey('messages')
        ->and($response->json('previous.2'))->not->toHaveKey('messages');
});

it('still returns the history for a conversation with a human and no previous ones', function () {
    $current = Conversation::factory()->for($this->contact)->for($this->atendimento)->create();
    Message::factory()->for($current)->create(['body' => 'Oi']);

    ($this->show)($current)->assertOk()
        ->assertJsonPath('conversation.with_ai', false)
        ->assertJsonPath('conversation.stage', 'ATENDIMENTO')
        ->assertJsonPath('conversation.returning', false)
        ->assertJsonCount(1, 'history')
        ->assertJsonPath('previous', [])
        ->assertJsonPath('has_more_previous', false);
});

it('reports with_ai false for a closed conversation in the ai stage', function () {
    $closed = Conversation::factory()->for($this->contact)->for($this->sdr)->closed()->create();

    ($this->show)($closed)->assertOk()->assertJsonPath('conversation.with_ai', false);
});

it('caps the history at the configured maximum, keeping the latest messages in order', function () {
    config(['services.n8n.history_max_messages' => 3]);
    $current = Conversation::factory()->for($this->contact)->for($this->sdr)->create();
    foreach (range(1, 5) as $number) {
        Message::factory()->for($current)->create(['body' => "Mensagem {$number}"]);
    }

    $response = ($this->show)($current)->assertOk();

    expect(collect($response->json('history'))->pluck('body')->all())->toBe(['Mensagem 3', 'Mensagem 4', 'Mensagem 5']);
});

it('answers 404 in json for a non numeric conversation id', function () {
    $this->getJson('/api/integrations/conversations/abc', integrationHeaders())->assertNotFound()->assertExactJson(['message' => 'Recurso não encontrado']);
    $this->postJson('/api/integrations/conversations/abc/ai-messages', ['body' => 'Oi'], integrationHeaders())->assertNotFound()->assertExactJson(['message' => 'Recurso não encontrado']);
    $this->postJson('/api/integrations/conversations/abc/handoff', [], integrationHeaders())->assertNotFound()->assertExactJson(['message' => 'Recurso não encontrado']);
});

it('serves the state without the contact snapshot, with the previous conversations', function () {
    closedConversation($this->contact, $this->noon->subDays(10), 'Contratou', 'Resumo um', 'Mensagem um');
    $returning = Conversation::factory()->for($this->contact)->for($this->sdr)->openedAt($this->noon)->create();
    $new = Conversation::factory()->for(Contact::factory()->create(['phone' => '+5511999990002']))->for($this->sdr)->create();

    $snapshotKey = 'contact_'.'context';

    foreach ([$returning, $new] as $conversation) {
        $response = ($this->show)($conversation)->assertOk()->assertJsonMissingPath($snapshotKey);

        expect(array_keys($response->json()))->toBe(['conversation', 'history', 'previous', 'has_more_previous', 'ai_messages', 'ai', 'prompt', 'knowledge', 'now', 'timezone'])
            ->and(array_keys($response->json('ai')))->toBe(['name', 'google_reviews_url', 'business_hours']);
        $response->assertJsonMissingPath('be'.'la');
    }

    ($this->show)($returning)->assertJsonCount(1, 'previous')->assertJsonPath('previous.0.summary', 'Resumo um')->assertJsonPath('has_more_previous', false);
    ($this->show)($new)->assertJsonPath('previous', [])->assertJsonPath('has_more_previous', false);
});

it('says the contact is returning only when there is a conversation before this one', function () {
    $first = Conversation::factory()->for($this->contact)->for($this->sdr)->closed()->openedAt($this->noon->subDays(10))->create();
    $current = Conversation::factory()->for($this->contact)->for($this->sdr)->openedAt($this->noon)->create();
    $stranger = Conversation::factory()->for($this->sdr)->openedAt($this->noon)->create();

    ($this->show)($current)->assertOk()->assertJsonPath('conversation.returning', true);
    // The one after it does not make the first a return, nor does the conversation of another contact.
    ($this->show)($first)->assertOk()->assertJsonPath('conversation.returning', false);
    ($this->show)($stranger)->assertOk()->assertJsonPath('conversation.returning', false);
});

it('tells which number the conversation happens by', function () {
    $default = WhatsappNumber::factory()->default()->create(['label' => 'Principal', 'phone_number_id' => '100000000000001']);
    $other = WhatsappNumber::factory()->create(['label' => 'Campanhas', 'phone_number_id' => '100000000000002']);
    $onDefault = Conversation::factory()->for($this->contact)->for($this->sdr)->openedAt($this->noon)->create();
    $onOther = Conversation::factory()->for($this->sdr)->create(['whatsapp_number_id' => $other->id]);

    ($this->show)($onDefault)->assertOk()->assertJsonPath('conversation.whatsapp', ['phone_number_id' => '100000000000001', 'label' => 'Principal']);
    ($this->show)($onOther)->assertOk()->assertJsonPath('conversation.whatsapp', ['phone_number_id' => '100000000000002', 'label' => 'Campanhas']);

    $default->update(['is_active' => false]);
    $other->update(['is_active' => false]);

    ($this->show)($onDefault)->assertOk()->assertJsonPath('conversation.whatsapp', null);
});

it('history carries the guidance of the current conversation with author team and leaves the other team notes out', function () {
    $current = Conversation::factory()->for($this->contact)->for($this->sdr)->openedAt($this->noon)->create();
    $guidance = Message::factory()->for($current)->note()->create(['body' => 'Orientação para a IA', 'meta' => ['note' => Message::NOTE_TEAM, 'for_ai' => true]]);
    Message::factory()->for($current)->note()->create(['body' => 'Nota da equipe fora da IA', 'meta' => ['note' => Message::NOTE_TEAM]]);
    Message::factory()->for($current)->note()->create(['body' => 'Nota de transferência', 'meta' => ['note' => Message::NOTE_TRANSFER]]);
    $aiNote = Message::factory()->for($current)->note()->create(['body' => 'Nota da IA']);
    $inbound = Message::factory()->for($current)->create(['body' => 'Oi']);

    $response = ($this->show)($current)->assertOk();
    $history = collect($response->json('history'))->keyBy('id');

    expect($history->keys()->all())->toBe([$guidance->id, $aiNote->id, $inbound->id])
        ->and($history[$guidance->id]['author'])->toBe('team')
        ->and($history[$aiNote->id]['author'])->toBe('ai')
        ->and($history[$inbound->id]['author'])->toBeNull();
    $response->assertDontSee('Nota da equipe fora da IA')->assertDontSee('Nota de transferência');
});

it('keeps the notes written after the take-over and the transfer note out, also when the conversation returns to the AI', function () {
    $ingrid = User::factory()->create();
    $current = Conversation::factory()->for($this->contact)->for($this->sdr)->openedAt($this->noon)->create();
    app(AddConversationNote::class)->handle($current, $ingrid, 'Orientação escrita com a IA');
    app(TakeOverFromAi::class)->handle($current, $ingrid);
    app(AddConversationNote::class)->handle($current->refresh(), $ingrid, 'Nota depois de assumir');
    app(TransferConversation::class)->handle($current->refresh(), $ingrid, stage: Stage::factory()->create(['name' => 'LOGÍSTICA']), note: 'Nota da transferência');
    app(MoveConversation::class)->handle($current->refresh(), $this->sdr, 0);

    $response = ($this->show)($current)->assertOk()->assertJsonPath('conversation.with_ai', true);
    $notes = collect($response->json('history'))->where('type', 'note');

    expect($notes->pluck('body')->all())->toBe(['Orientação escrita com a IA'])
        ->and($notes->first()['author'])->toBe('team');
});

it('the previous conversation leaves every team note out, guidance included, and keeps the notes of the AI', function () {
    $previous = closedConversation($this->contact, $this->noon->subDays(5), 'Preço', 'Resumo', 'Mensagem anterior');
    Message::factory()->for($previous)->note()->create(['body' => 'Orientação antiga', 'meta' => ['note' => Message::NOTE_TEAM, 'for_ai' => true]]);
    Message::factory()->for($previous)->note()->create(['body' => 'Nota da equipe', 'meta' => ['note' => Message::NOTE_TEAM]]);
    Message::factory()->for($previous)->note()->create(['body' => 'Nota de transferência', 'meta' => ['note' => Message::NOTE_TRANSFER]]);
    Message::factory()->for($previous)->note()->create(['body' => 'Nota da IA']);
    $current = Conversation::factory()->for($this->contact)->for($this->sdr)->openedAt($this->noon)->create();

    $messages = ($this->show)($current)->assertOk()->json('previous.0.messages');

    expect(collect($messages)->pluck('body')->all())->toBe(['Mensagem anterior', 'Nota da IA'])
        ->and($messages[1]['author'])->toBe('ai');
});

it('a team note whose author was deleted still stays out of previous', function () {
    $previous = closedConversation($this->contact, $this->noon->subDays(5), 'Preço', 'Resumo', 'Mensagem anterior');
    Message::factory()->for($previous)->note()->create(['body' => 'Nota órfã', 'user_id' => null, 'meta' => ['note' => Message::NOTE_TEAM, 'for_ai' => true]]);
    $current = Conversation::factory()->for($this->contact)->for($this->sdr)->openedAt($this->noon)->create();

    $messages = ($this->show)($current)->assertOk()->json('previous.0.messages');

    expect(collect($messages)->pluck('body')->all())->toBe(['Mensagem anterior']);
});

it('serves the guidance in the history of a simulation too', function () {
    $conversation = Conversation::factory()->simulation()->for($this->sdr)->for(Contact::factory()->simulation())->create();
    Simulation::factory()->create(['conversation_id' => $conversation->id]);
    $note = app(AddConversationNote::class)->handle($conversation, User::factory()->create(), 'Orientação na simulação');

    $history = ($this->show)($conversation)->assertOk()->json('history');

    expect(collect($history)->pluck('id')->all())->toBe([$note->id])
        ->and($history[0]['author'])->toBe('team');
});

it('sends the knowledge in force, by title, and nothing else', function () {
    CarbonImmutable::setTestNow('2026-11-18 15:00:00');
    AiKnowledge::factory()->create(['title' => 'Temporada de cruzeiros', 'keywords' => null, 'content' => 'Os navios saem do Porto de Santos.']);
    AiKnowledge::factory()->create(['title' => 'Primavera Sound', 'keywords' => 'primavera, PS', 'content' => 'Festival em Interlagos.', 'expires_on' => '2026-11-18']);
    AiKnowledge::factory()->testing()->create(['title' => 'Ainda conferindo']);
    AiKnowledge::factory()->inactive()->create(['title' => 'Desligado']);
    AiKnowledge::factory()->create(['title' => 'Já passou', 'expires_on' => '2026-11-17']);
    $conversation = Conversation::factory()->for($this->contact)->for($this->sdr)->create();

    ($this->show)($conversation)->assertOk()->assertJsonPath('knowledge', [
        ['title' => 'Primavera Sound', 'keywords' => 'primavera, PS', 'content' => 'Festival em Interlagos.'],
        ['title' => 'Temporada de cruzeiros', 'keywords' => null, 'content' => 'Os navios saem do Porto de Santos.'],
    ]);
});

it('sends an empty knowledge list when the team taught nothing', function () {
    $conversation = Conversation::factory()->for($this->contact)->for($this->sdr)->create();

    ($this->show)($conversation)->assertOk()->assertJsonPath('knowledge', []);
});

it('sends the knowledge under test only to a simulated conversation', function () {
    AiKnowledge::factory()->create(['title' => 'Ativo']);
    AiKnowledge::factory()->testing()->create(['title' => 'Em teste']);
    AiKnowledge::factory()->inactive()->create(['title' => 'Inativo']);
    $real = Conversation::factory()->for($this->contact)->for($this->sdr)->create();
    $simulation = Simulation::factory()->create([
        'conversation_id' => Conversation::factory()->simulation()->for($this->sdr)->for(Contact::factory()->simulation()),
    ]);

    ($this->show)($real)->assertOk()->assertJsonPath('knowledge.*.title', ['Ativo']);
    $this->getJson("/api/integrations/conversations/{$simulation->conversation_id}", integrationHeaders())
        ->assertOk()
        ->assertJsonPath('knowledge.*.title', ['Ativo', 'Em teste']);
});

it('keeps the email alert note out of the history and of the previous conversations', function () {
    $previous = closedConversation($this->contact, $this->noon->subDays(5), 'Preço', 'Resumo', 'Mensagem anterior');
    Message::factory()->for($previous)->note()->create(['body' => 'Alerta antigo', 'meta' => ['note' => Message::NOTE_EMAIL_ALERT]]);
    $current = Conversation::factory()->for($this->contact)->for($this->sdr)->openedAt($this->noon)->create();
    Message::factory()->for($current)->note()->create(['body' => 'Alerta atual', 'meta' => ['note' => Message::NOTE_EMAIL_ALERT]]);
    Message::factory()->for($current)->create(['body' => 'Oi']);

    $response = ($this->show)($current)->assertOk();

    expect(collect($response->json('history'))->pluck('body')->all())->toBe(['Oi'])
        ->and(collect($response->json('previous.0.messages'))->pluck('body')->all())->toBe(['Mensagem anterior']);
    $response->assertDontSee('Alerta atual')->assertDontSee('Alerta antigo');
});

it('history leaves the phone alert note out', function () {
    $current = Conversation::factory()->create(['contact_id' => $this->contact->id, 'stage_id' => $this->sdr->id]);
    Message::factory()->for($current)->note()->create(['body' => 'Alerta de telefone', 'meta' => ['note' => Message::NOTE_PHONE_ALERT]]);

    $response = ($this->show)($current)->assertOk();

    expect(collect($response->json('history'))->pluck('body')->all())->not->toContain('Alerta de telefone');
});

it('tells what the lead quoted, also inside the previous conversation', function () {
    $previous = closedConversation($this->contact, $this->noon->subDays(30), 'Preço', 'Resumo', 'Mensagem antiga');
    $quote = Message::factory()->for($previous)->create(['type' => 'ai', 'sender_name' => 'Zeta', 'body' => 'Orçamento: R$ 300', 'wamid' => 'wamid.orc']);
    Message::factory()->for($previous)->create(['type' => 'inbound', 'body' => 'Fechado', 'reply_to_message_id' => $quote->id]);
    $current = Conversation::factory()->for($this->contact)->for($this->sdr)->create();
    $aiNote = Message::factory()->for($current)->create(['type' => 'ai', 'sender_name' => 'Zeta', 'body' => 'Para qual data?', 'wamid' => 'wamid.data']);
    Message::factory()->for($current)->create(['type' => 'inbound', 'body' => 'Dia 20', 'reply_to_message_id' => $aiNote->id]);

    $response = ($this->show)($current)->assertOk();

    $expected = ['id' => $aiNote->id, 'type' => 'ai', 'author' => 'ai', 'excerpt' => 'Para qual data?'];
    expect($response->json('history.0.reply_to'))->toBeNull()
        ->and($response->json('history.1.reply_to'))->toBe($expected)
        ->and($response->json('previous.0.messages.2.reply_to'))->toBe(['id' => $quote->id, 'type' => 'ai', 'author' => 'ai', 'excerpt' => 'Orçamento: R$ 300'])
        ->and($response->json('previous.0.messages.0.reply_to'))->toBeNull();
});

it('fills the ai block from the configured name, reviews link and business hours', function () {
    useAiConfiguration([
        'name' => 'Assistente',
        'googleReviewsUrl' => 'https://exemplo.invalido/avaliacoes',
        'businessHours' => 'de segunda a sexta, das 9h às 18h',
    ]);
    $conversation = Conversation::factory()->for($this->contact)->for($this->sdr)->create();

    ($this->show)($conversation)->assertOk()->assertJsonPath('ai', [
        'name' => 'Assistente',
        'google_reviews_url' => 'https://exemplo.invalido/avaliacoes',
        'business_hours' => 'de segunda a sexta, das 9h às 18h',
    ]);
});

it('tells where the delivery of each reply of the AI is, and null for everything else', function () {
    $current = Conversation::factory()->for($this->contact)->for($this->sdr)->create();
    Message::factory()->for($current)->create();
    Message::factory()->for($current)->ai()->create(['delivery_status' => 'failed']);
    Message::factory()->for($current)->ai()->create(['delivery_status' => 'read']);
    Message::factory()->for($current)->ai()->create();
    Message::factory()->for($current)->outbound(User::factory()->create())->create(['delivery_status' => 'sent']);

    $history = ($this->show)($current)->assertOk()->json('history');

    expect(array_map(fn (array $item): array => [$item['type'], $item['delivery_status']], $history))->toBe([
        ['inbound', null],
        ['ai', 'failed'],
        ['ai', 'read'],
        ['ai', null],
        ['outbound', null],
    ]);
});

it('hands over the prompt of the company, built from its configuration', function () {
    $configuration = useAiConfiguration([
        'name' => 'Lia Inventada',
        'segment' => 'outro-segmento',
        'companyText' => 'Pizzaria Inventada, de massa fina.',
    ]);
    $conversation = Conversation::factory()->for($this->contact)->for($this->sdr)->create();

    $prompt = ($this->show)($conversation)->assertOk()->json('prompt');

    expect($prompt)->toBe(PromptBuilder::build($configuration))
        ->toContain('Você é Lia Inventada')
        ->toContain('Pizzaria Inventada, de massa fina.')
        ->toContain('{{history}}');
});

it('hands over the display timezone of the company', function () {
    $conversation = Conversation::factory()->for($this->contact)->for($this->sdr)->create();

    ($this->show)($conversation)->assertOk()->assertJsonPath('timezone', TenantSettings::DEFAULT_DISPLAY_TIMEZONE);

    useDisplayTimezone('America/Manaus');

    ($this->show)($conversation)->assertOk()->assertJsonPath('timezone', 'America/Manaus');
});

it('hands over the prompt and the timezone to a simulation, with the AI turned off', function () {
    useAiConfiguration(['name' => 'Lia Inventada', 'enabled' => false]);
    $conversation = Conversation::factory()->simulation()->for($this->sdr)->for(Contact::factory()->simulation())->create();
    Simulation::factory()->create(['conversation_id' => $conversation->id]);

    $response = ($this->show)($conversation)->assertOk()->assertJsonPath('timezone', TenantSettings::DEFAULT_DISPLAY_TIMEZONE);

    expect($response->json('prompt'))->toContain('Você é Lia Inventada');
});

it('hands over a prompt also for a company that configured nothing', function () {
    $conversation = Conversation::factory()->for($this->contact)->for($this->sdr)->create();

    ($this->show)($conversation)->assertOk()->assertJsonPath('prompt', PromptBuilder::build(AiConfiguration::defaults()));
});
