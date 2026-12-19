<?php

use App\Actions\Atendimento\SendTemplateMessage;
use App\Enums\DeliveryStatus;
use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Jobs\DeliverWhatsappMessage;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;
use App\Models\WhatsappNumber;
use App\Models\WhatsappTemplate;
use App\Services\Whatsapp\WhatsappCloudApi;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeWhatsappCloudApi;

beforeEach(function () {
    Queue::fake();
    fakeWhatsapp();
    $this->number = WhatsappNumber::factory()->default()->create();
    $this->template = WhatsappTemplate::factory()->for($this->number, 'number')->withContactName()
        ->create(['name' => 'retomada_atendimento', 'body' => 'Olá, {{1}}! Podemos continuar o seu atendimento?']);
    $this->user = User::factory()->create(['name' => 'Ingrid']);
    $this->contact = Contact::factory()->create(['name' => 'Marina Exemplo']);
    $this->conversation = Conversation::factory()->for($this->contact)->assignedTo($this->user)
        ->create(['last_inbound_at' => now()->subDays(3), 'unread_count' => 2]);
});

it('records the re-engagement message with the template and queues its delivery', function () {
    $message = app(SendTemplateMessage::class)->handle($this->conversation, $this->user, $this->template);

    $this->conversation->refresh();

    expect($message->type)->toBe(MessageType::Outbound)
        ->and($message->kind)->toBe(MessageKind::Text)
        ->and($message->body)->toBe('Olá, Marina! Podemos continuar o seu atendimento?')
        ->and($message->user_id)->toBe($this->user->id)
        ->and($message->sender_name)->toBe('Ingrid')
        ->and($message->meta)->toBe(['template' => ['name' => 'retomada_atendimento', 'language' => 'pt_BR', 'parameters' => ['Marina'], 'whatsapp_number_id' => $this->number->id]])
        ->and($message->fresh()->delivery_status)->toBe(DeliveryStatus::Pending)
        ->and($this->conversation->last_message_preview)->toBe('Olá, Marina! Podemos continuar o seu atendimento?')
        ->and($this->conversation->unread_count)->toBe(0);
    Queue::assertPushed(DeliverWhatsappMessage::class, fn (DeliverWhatsappMessage $job): bool => $job->messageId === $message->id);
});

it('sends a template without variables as it is', function () {
    $plain = WhatsappTemplate::factory()->for($this->number, 'number')->create(['body' => 'Olá! Podemos continuar?']);

    $message = app(SendTemplateMessage::class)->handle($this->conversation, $this->user, $plain);

    expect($message->body)->toBe('Olá! Podemos continuar?')
        ->and($message->meta['template']['parameters'])->toBe([]);
});

it('accepts a pending conversation and takes over a colleague\'s one, like a reply does', function () {
    $pending = Conversation::factory()->create();
    $colleague = Conversation::factory()->assignedTo(User::factory()->create(['name' => 'Aliah']))->create();

    app(SendTemplateMessage::class)->handle($pending, $this->user, $this->template);
    app(SendTemplateMessage::class)->handle($colleague, $this->user, $this->template);

    expect($pending->fresh()->assigned_user_id)->toBe($this->user->id)
        ->and($pending->messages()->where('type', MessageType::Event)->value('body'))->toBe('Ingrid aceitou o atendimento')
        ->and($colleague->fresh()->assigned_user_id)->toBe($this->user->id);
});

it('also works inside the 24h window', function () {
    $this->conversation->update(['last_inbound_at' => now()->subHour()]);

    expect(app(SendTemplateMessage::class)->handle($this->conversation, $this->user, $this->template)->fresh()->delivery_status)
        ->toBe(DeliveryStatus::Pending);
});

it('refuses while WhatsApp is not configured', function () {
    app()->instance(WhatsappCloudApi::class, FakeWhatsappCloudApi::sending()->unconfigured());

    expect(fn () => app(SendTemplateMessage::class)->handle($this->conversation, $this->user, $this->template))
        ->toThrow(ConversationActionNotAllowed::class, 'WhatsApp não configurado neste ambiente');

    Queue::assertNothingPushed();
});

it('refuses a closed conversation, one with the ai and a simulated one', function () {
    $closed = Conversation::factory()->closed()->create();
    $withAi = Conversation::factory()->for(Stage::factory()->handledByAi())->create();
    $simulated = Conversation::factory()->simulation()->for(Contact::factory()->simulation())->assignedTo($this->user)->create();

    foreach ([$closed, $withAi] as $conversation) {
        expect(fn () => app(SendTemplateMessage::class)->handle($conversation, $this->user, $this->template))
            ->toThrow(ConversationActionNotAllowed::class, 'Esta conversa não aceita mensagens');
    }

    expect(fn () => app(SendTemplateMessage::class)->handle($simulated, $this->user, $this->template))
        ->toThrow(ConversationActionNotAllowed::class, 'Simulações não enviam mensagens pelo WhatsApp');

    Queue::assertNothingPushed();
});

it('refuses while no number is active', function () {
    $this->number->update(['is_active' => false]);

    expect(fn () => app(SendTemplateMessage::class)->handle($this->conversation, $this->user, $this->template))
        ->toThrow(ConversationActionNotAllowed::class, 'Nenhum número do WhatsApp ativo: cadastre um em Números do WhatsApp');
});

it('refuses an inactive template, changing nothing', function () {
    $inactive = WhatsappTemplate::factory()->for($this->number, 'number')->inactive()->create();
    $pending = Conversation::factory()->create();

    expect(fn () => app(SendTemplateMessage::class)->handle($pending, $this->user, $inactive))
        ->toThrow(ConversationActionNotAllowed::class, 'Esta mensagem de retomada está desativada');

    expect($pending->fresh()->assigned_user_id)->toBeNull()
        ->and($pending->messages()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('fills the second variable with the first name of who sends the template', function () {
    $template = WhatsappTemplate::factory()->for($this->number, 'number')->withContactName()->create([
        'name' => '11999990100_contato_basico',
        'body' => 'Olá {{1}}, tudo bem? Sou {{2}} da Loja Exemplo. Consegue falar comigo?',
        'uses_attendant_name' => true,
    ]);

    $message = app(SendTemplateMessage::class)->handle($this->conversation, $this->user, $template);

    expect($message->body)->toBe('Olá Marina, tudo bem? Sou Ingrid da Loja Exemplo. Consegue falar comigo?')
        ->and($message->meta['template'])->toBe(['name' => '11999990100_contato_basico', 'language' => 'pt_BR', 'parameters' => ['Marina', 'Ingrid'], 'whatsapp_number_id' => $this->number->id]);
});

it('moves the conversation to the number of the template, closes the window when the client never wrote there and records who did it', function () {
    $campaigns = WhatsappNumber::factory()->create(['label' => 'Campanhas', 'phone' => '+5511999990200']);
    $template = WhatsappTemplate::factory()->for($campaigns, 'number')->create(['body' => 'Olá! Podemos continuar?']);
    $this->conversation->update(['whatsapp_number_id' => $this->number->id, 'last_inbound_at' => now()->subHour()]);

    $message = app(SendTemplateMessage::class)->handle($this->conversation, $this->user, $template);

    $this->conversation->refresh();
    $events = $this->conversation->messages()->where('type', MessageType::Event)->orderBy('id')->get();

    expect($this->conversation->whatsapp_number_id)->toBe($campaigns->id)
        ->and($this->conversation->last_inbound_at)->toBeNull()
        ->and($this->conversation->whatsappWindowOpen())->toBeFalse()
        ->and($message->meta['template']['whatsapp_number_id'])->toBe($campaigns->id)
        ->and($events->pluck('body')->all())->toBe(['Ingrid passou a conversa para o número Campanhas (+55 (11) 99999-0200)'])
        ->and($events->first()->id)->toBeLessThan($message->id);
    Queue::assertPushed(DeliverWhatsappMessage::class, fn (DeliverWhatsappMessage $job): bool => $job->messageId === $message->id);
});

it('takes the window of the number of the template when the client wrote there lately', function () {
    $campaigns = WhatsappNumber::factory()->create(['label' => 'Campanhas', 'phone' => '+5511999990200']);
    $template = WhatsappTemplate::factory()->for($campaigns, 'number')->create();
    $this->conversation->update(['whatsapp_number_id' => $this->number->id, 'last_inbound_at' => now()->subMinutes(5)]);
    $wroteAt = now()->subHours(2)->startOfSecond();
    Message::factory()->for($this->conversation)->create(['whatsapp_number_id' => $campaigns->id, 'created_at' => $wroteAt]);

    app(SendTemplateMessage::class)->handle($this->conversation, $this->user, $template);

    $this->conversation->refresh();

    expect($this->conversation->whatsapp_number_id)->toBe($campaigns->id)
        ->and($this->conversation->last_inbound_at?->equalTo($wroteAt))->toBeTrue()
        ->and($this->conversation->whatsappWindowOpen())->toBeTrue();
});

it('changes nothing about the number when the template is of the number the conversation already goes out by', function (bool $hasOwnNumber) {
    $inboundAt = now()->subHours(2)->startOfSecond();
    $this->conversation->update(['whatsapp_number_id' => $hasOwnNumber ? $this->number->id : null, 'last_inbound_at' => $inboundAt]);

    app(SendTemplateMessage::class)->handle($this->conversation, $this->user, $this->template);

    $this->conversation->refresh();

    expect($this->conversation->whatsapp_number_id)->toBe($hasOwnNumber ? $this->number->id : null)
        ->and($this->conversation->last_inbound_at?->equalTo($inboundAt))->toBeTrue()
        ->and($this->conversation->messages()->where('type', MessageType::Event)->exists())->toBeFalse();
})->with(['its own number' => [true], 'no number of its own, goes out by the default' => [false]]);

it('refuses a template whose number is inactive, changing nothing', function () {
    $off = WhatsappNumber::factory()->create(['is_active' => false]);
    $template = WhatsappTemplate::factory()->for($off, 'number')->create();

    expect(fn () => app(SendTemplateMessage::class)->handle($this->conversation, $this->user, $template))
        ->toThrow(ConversationActionNotAllowed::class, 'O número deste modelo está desativado');

    expect($this->conversation->messages()->count())->toBe(0)
        ->and($this->conversation->fresh()->whatsapp_number_id)->toBeNull();
    Queue::assertNothingPushed();
});
