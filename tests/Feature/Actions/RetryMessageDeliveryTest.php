<?php

use App\Actions\Atendimento\RetryMessageDelivery;
use App\Enums\DeliveryStatus;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Jobs\DeliverWhatsappMessage;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;
use App\Models\WhatsappNumber;
use App\Services\Whatsapp\WhatsappCloudApi;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    fakeWhatsapp();
    $this->number = WhatsappNumber::factory()->default()->create();
    $this->user = User::factory()->create();
    $this->conversation = Conversation::factory()->assignedTo($this->user)->withWindowOpen($this->number)->create();
    $this->failed = fn (array $attributes = [], ?Conversation $conversation = null): Message => Message::factory()
        ->for($conversation ?? $this->conversation)
        ->create(['type' => 'outbound', 'delivery_status' => 'failed', 'delivery_error' => 'HTTP 503', ...$attributes]);
});

it('puts a failed message back in the queue as a new delivery', function () {
    $message = ($this->failed)(['wamid' => 'wamid.antiga', 'meta' => ['delivery' => ['sent_at' => '2026-11-10T15:00:00+00:00']]]);

    $retried = app(RetryMessageDelivery::class)->handle($message, $this->user);

    expect($retried->delivery_status)->toBe(DeliveryStatus::Pending)
        ->and($retried->delivery_error)->toBeNull()
        ->and($retried->wamid)->toBeNull()
        ->and($retried->meta['delivery']['previous_wamids'])->toBe(['wamid.antiga']);
    Queue::assertPushed(DeliverWhatsappMessage::class, fn (DeliverWhatsappMessage $job): bool => $job->messageId === $message->id);
});

it('refuses a second retry while the first is still on its way', function () {
    $message = ($this->failed)();
    app(RetryMessageDelivery::class)->handle($message, $this->user);

    expect(fn () => app(RetryMessageDelivery::class)->handle($message->fresh(), $this->user))
        ->toThrow(ConversationActionNotAllowed::class, 'Esta mensagem não está com falha de envio');

    Queue::assertPushed(DeliverWhatsappMessage::class, 1);
});

it('refuses to retry what did not fail', function (array $attributes) {
    $message = ($this->failed)($attributes);

    expect(fn () => app(RetryMessageDelivery::class)->handle($message, $this->user))
        ->toThrow(ConversationActionNotAllowed::class, 'Esta mensagem não está com falha de envio');
})->with([
    'sent' => [['delivery_status' => 'sent']],
    'never sent by the panel' => [['delivery_status' => null]],
    'from the client' => [['type' => 'inbound']],
]);

it('refuses to retry in a closed conversation or one with the ai', function () {
    $closed = Conversation::factory()->closed()->create();
    $withAi = Conversation::factory()->for(Stage::factory()->handledByAi())->withWindowOpen()->create();

    expect(fn () => app(RetryMessageDelivery::class)->handle(($this->failed)(conversation: $closed), $this->user))
        ->toThrow(ConversationActionNotAllowed::class, 'Esta conversa não aceita mensagens')
        ->and(fn () => app(RetryMessageDelivery::class)->handle(($this->failed)(conversation: $withAi), $this->user))
        ->toThrow(ConversationActionNotAllowed::class, 'Esta conversa não aceita mensagens');
});

it('refuses to retry free text after the window closed, but retries a template', function () {
    $this->conversation->update(['last_inbound_at' => now()->subHours(30)]);
    $text = ($this->failed)();
    $template = ($this->failed)(['meta' => ['template' => ['name' => 'retomada', 'language' => 'pt_BR', 'parameters' => []]]]);

    expect(fn () => app(RetryMessageDelivery::class)->handle($text, $this->user))
        ->toThrow(ConversationActionNotAllowed::class, 'Fora da janela de 24 horas: envie uma mensagem de retomada');

    expect(app(RetryMessageDelivery::class)->handle($template, $this->user)->delivery_status)->toBe(DeliveryStatus::Pending);
});

it('refuses to retry while no number is active', function () {
    $this->number->update(['is_active' => false]);

    expect(fn () => app(RetryMessageDelivery::class)->handle(($this->failed)(), $this->user))
        ->toThrow(ConversationActionNotAllowed::class, 'Nenhum número do WhatsApp ativo: cadastre um em Números do WhatsApp');
});

it('lets a message stuck as sending for more than five minutes be sent again', function () {
    $stuck = ($this->failed)(['delivery_status' => 'pending', 'delivery_error' => null, 'meta' => ['delivery' => ['sending' => true]], 'updated_at' => now()->subMinutes(6)]);
    $fresh = ($this->failed)(['delivery_status' => 'pending', 'delivery_error' => null, 'updated_at' => now()->subMinutes(2)]);

    expect($stuck->fresh()->isDeliveryStuck())->toBeTrue()
        ->and($fresh->fresh()->isDeliveryStuck())->toBeFalse();

    $retried = app(RetryMessageDelivery::class)->handle($stuck, $this->user);

    expect($retried->delivery_status)->toBe(DeliveryStatus::Pending)
        ->and($retried->meta['delivery']['sending'] ?? false)->toBeFalse();
    Queue::assertPushed(DeliverWhatsappMessage::class, 1);

    expect(fn () => app(RetryMessageDelivery::class)->handle($fresh, $this->user))
        ->toThrow(ConversationActionNotAllowed::class, 'Esta mensagem não está com falha de envio');
});

it('retries a template of another number without moving the conversation or recording an event', function () {
    $campaigns = WhatsappNumber::factory()->create();
    $message = ($this->failed)(['meta' => ['template' => ['name' => 'retomada', 'language' => 'pt_BR', 'parameters' => [], 'whatsapp_number_id' => $campaigns->id]]]);
    $inboundAt = $this->conversation->last_inbound_at;

    app(RetryMessageDelivery::class)->handle($message, $this->user);

    $this->conversation->refresh();

    expect($this->conversation->whatsapp_number_id)->toBe($this->number->id)
        ->and($this->conversation->last_inbound_at?->equalTo($inboundAt))->toBeTrue()
        ->and($this->conversation->messages()->where('type', 'event')->exists())->toBeFalse();
    Queue::assertPushed(DeliverWhatsappMessage::class, fn (DeliverWhatsappMessage $job): bool => $job->messageId === $message->id);
});

it('keeps the quote in the new delivery, unless Meta already refused it', function (array $delivery, ?string $expected) {
    $api = fakeWhatsapp();
    $quoted = Message::factory()->for($this->conversation)->create(['type' => 'inbound', 'body' => 'Qual o valor?', 'wamid' => 'wamid.citada']);
    $message = ($this->failed)(['reply_to_message_id' => $quoted->id, 'meta' => $delivery === [] ? null : ['delivery' => $delivery]]);

    app(RetryMessageDelivery::class)->handle($message, $this->user);
    (new DeliverWhatsappMessage($message->id))->handle(app(WhatsappCloudApi::class));

    expect($api->sent)->toHaveCount(1)
        ->and($api->sent[0]['reply_to'])->toBe($expected)
        ->and($message->fresh()->delivery_status)->toBe(DeliveryStatus::Sent);
})->with([
    'quote kept' => [[], 'wamid.citada'],
    'quote already refused' => [['reply_dropped' => true, 'sending' => false], null],
]);
