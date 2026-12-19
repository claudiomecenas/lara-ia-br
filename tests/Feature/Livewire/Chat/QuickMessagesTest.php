<?php

use App\Actions\Atendimento\SendAgentMedia;
use App\Enums\DeliveryStatus;
use App\Enums\MessageKind;
use App\Jobs\DeliverWhatsappMessage;
use App\Livewire\Chat\ConversationThread;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\QuickMessage;
use App\Models\User;
use App\Models\WhatsappNumber;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Renderless;
use Livewire\Livewire;

beforeEach(function () {
    Queue::fake();
    Storage::fake('s3');
    $this->me = loginAsAttendant();
    fakeWhatsapp();
    $this->number = WhatsappNumber::factory()->default()->create();
    $this->conversation = Conversation::factory()->assignedTo($this->me)->withWindowOpen($this->number)->create();
    $this->quick = QuickMessage::factory()->create(['title' => 'Boas-vindas', 'body' => 'Olá! Como podemos ajudar?']);
    $this->thread = fn (?Conversation $conversation = null) => Livewire::test(ConversationThread::class, ['conversationId' => ($conversation ?? $this->conversation)->id]);
    $this->sent = fn (?Conversation $conversation = null) => Message::query()->where('conversation_id', ($conversation ?? $this->conversation)->id)->get();
});

it('loads only active quick messages ordered by title, fresh on every call', function () {
    QuickMessage::factory()->create(['title' => 'b ativa']);
    QuickMessage::factory()->create(['title' => 'A ativa']);
    QuickMessage::factory()->inactive()->create(['title' => 'Inativa']);

    $thread = ($this->thread)();
    $list = $thread->instance()->loadQuickMessages();

    expect(array_column($list, 'title'))->toBe(['A ativa', 'b ativa', 'Boas-vindas'])
        ->and($list[2])->toBe(['id' => $this->quick->id, 'title' => 'Boas-vindas', 'body' => 'Olá! Como podemos ajudar?', 'images' => []]);

    $this->quick->update(['body' => 'Texto novo']);
    QuickMessage::query()->where('title', 'A ativa')->update(['is_active' => false]);

    $again = $thread->instance()->loadQuickMessages();

    expect(array_column($again, 'title'))->toBe(['b ativa', 'Boas-vindas'])
        ->and($again[1]['body'])->toBe('Texto novo');
});

it('loads the list without rendering the thread again', function () {
    ($this->thread)()->call('loadQuickMessages')->assertReturned(fn (array $list): bool => $list[0]['title'] === 'Boas-vindas');

    expect((new ReflectionMethod(ConversationThread::class, 'loadQuickMessages'))->getAttributes(Renderless::class))->toHaveCount(1);
});

it('sends a quick message as a team message through the delivery queue', function () {
    ($this->thread)()
        ->call('sendQuickMessage', $this->quick->id)
        ->assertDispatched('conversation-updated');

    $messages = ($this->sent)();

    expect($messages)->toHaveCount(1)
        ->and($messages[0]->body)->toBe('Olá! Como podemos ajudar?')
        ->and($messages[0]->user_id)->toBe($this->me->id)
        ->and($messages[0]->delivery_status)->toBe(DeliveryStatus::Pending);

    Queue::assertPushed(DeliverWhatsappMessage::class, 1);
});

it('leaves what was typed in the field', function () {
    ($this->thread)()
        ->set('body', 'rascunho')
        ->call('sendQuickMessage', $this->quick->id)
        ->assertSet('body', 'rascunho');

    expect(($this->sent)())->toHaveCount(1);
});

it('gives the conversation to who sends, as typing does', function (Closure $make) {
    $conversation = $make($this->number);

    ($this->thread)($conversation)->call('sendQuickMessage', $this->quick->id);

    expect($conversation->fresh()?->assigned_user_id)->toBe($this->me->id)
        ->and(($this->sent)($conversation)->where('body', 'Olá! Como podemos ajudar?'))->toHaveCount(1);
})->with([
    'pending conversation' => [fn (WhatsappNumber $number) => Conversation::factory()->withWindowOpen($number)->create()],
    'conversation of a colleague' => [fn (WhatsappNumber $number) => Conversation::factory()->assignedTo(User::factory()->create())->withWindowOpen($number)->create()],
]);

it('does not send a quick message that is no longer available', function (Closure $spoil) {
    $spoil($this->quick);

    ($this->thread)()
        ->call('sendQuickMessage', $this->quick->id)
        ->assertNotified('Esta mensagem rápida não está mais disponível');

    expect(($this->sent)())->toHaveCount(0);
    Queue::assertNothingPushed();
})->with([
    'inactive' => [fn (QuickMessage $quick) => $quick->update(['is_active' => false])],
    'deleted' => [fn (QuickMessage $quick) => $quick->delete()],
]);

it('does not send in note mode', function () {
    ($this->thread)()
        ->set('noteMode', true)
        ->call('sendQuickMessage', $this->quick->id)
        ->assertNotified('Saia da nota interna para enviar uma mensagem rápida.');

    expect(($this->sent)())->toHaveCount(0);
    Queue::assertNothingPushed();
});

it('does not send from the notes-only field, outside the window', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create(['whatsapp_number_id' => $this->number->id, 'last_inbound_at' => now()->subDays(2)]);

    ($this->thread)($conversation)
        ->assertSet('notesOnlyField', true)
        ->call('sendQuickMessage', $this->quick->id);

    expect(($this->sent)($conversation))->toHaveCount(0);
    Queue::assertNothingPushed();
});

it('turns the refusal of the Action into a notification', function () {
    $conversation = Conversation::factory()->closed()->create();

    ($this->thread)($conversation)
        ->call('sendQuickMessage', $this->quick->id)
        ->assertNotified('Esta conversa não aceita mensagens');

    expect(($this->sent)($conversation))->toHaveCount(0);
    Queue::assertNothingPushed();
});

it('sends the body exactly, with line breaks, quotes and emoji', function () {
    $body = "Olá \"amigo\" 😀\nSegunda linha </script> {{ x }}";
    $quick = QuickMessage::factory()->create(['body' => $body]);

    ($this->thread)()->call('sendQuickMessage', $quick->id);

    expect(($this->sent)()->sole()->body)->toBe($body);
});

it('sends twice only when called twice', function () {
    ($this->thread)()
        ->call('sendQuickMessage', $this->quick->id)
        ->call('sendQuickMessage', $this->quick->id);

    expect(($this->sent)())->toHaveCount(2);
});

it('lists the image addresses in order and an empty body for image-only', function () {
    $quick = QuickMessage::factory()->withImages(2)->create(['title' => 'Mapa do portão', 'body' => null]);

    $item = collect(($this->thread)()->instance()->loadQuickMessages())->firstWhere('id', $quick->id);

    expect($item)->toBe([
        'id' => $quick->id,
        'title' => 'Mapa do portão',
        'body' => '',
        'images' => [route('quick-messages.image', [$quick, 0]), route('quick-messages.image', [$quick, 1])],
    ]);
});

it('sends a quick message with images as image messages with the caption on the first', function () {
    $quick = QuickMessage::factory()->withImages(2)->create(['body' => 'Saída pelo portão B']);

    ($this->thread)()
        ->call('sendQuickMessage', $quick->id)
        ->assertDispatched('conversation-updated');

    $messages = ($this->sent)()->sortBy('id')->values();

    expect($messages)->toHaveCount(2)
        ->and($messages->every(fn (Message $message): bool => $message->kind === MessageKind::Image))->toBeTrue()
        ->and($messages[0]->meta['caption'] ?? null)->toBe('Saída pelo portão B')
        ->and($messages[0]->body)->toBe('Saída pelo portão B')
        ->and($messages[1]->meta['caption'] ?? null)->toBeNull()
        ->and($messages[1]->body)->not->toBe('Saída pelo portão B');

    Queue::assertPushed(DeliverWhatsappMessage::class, 1);
});

it('sends an image-only quick message without caption', function () {
    $quick = QuickMessage::factory()->withImages(1)->create(['body' => null]);

    ($this->thread)()->call('sendQuickMessage', $quick->id);

    $message = ($this->sent)()->sole();

    expect($message->kind)->toBe(MessageKind::Image)
        ->and($message->meta['caption'] ?? null)->toBeNull();

    Queue::assertPushed(DeliverWhatsappMessage::class, 1);
});

it('sends nothing when an image is missing from the disk', function () {
    $quick = QuickMessage::factory()->withImages(2)->create(['body' => 'Saída pelo portão B']);
    Storage::disk(Message::MEDIA_DISK)->delete($quick->images[1]);

    ($this->thread)()
        ->call('sendQuickMessage', $quick->id)
        ->assertNotified('Uma imagem desta mensagem rápida não foi encontrada. Confira o cadastro.');

    expect(($this->sent)())->toHaveCount(0);
    Queue::assertNothingPushed();
});

it('treats an image path outside the quick message folder as missing', function () {
    $quick = QuickMessage::factory()->withImages(1)->create();
    Storage::disk(Message::MEDIA_DISK)->put('whatsapp/1/outra.jpg', Storage::disk(Message::MEDIA_DISK)->get($quick->images[0]) ?? '');
    QuickMessage::query()->whereKey($quick->id)->update(['images' => json_encode(['whatsapp/1/outra.jpg'])]);

    ($this->thread)()
        ->call('sendQuickMessage', $quick->id)
        ->assertNotified('Uma imagem desta mensagem rápida não foi encontrada. Confira o cadastro.');

    expect(($this->sent)())->toHaveCount(0);
});

it('sends nothing for a quick message with images deactivated after the list opened', function () {
    $quick = QuickMessage::factory()->withImages(1)->create();
    $thread = ($this->thread)();
    $thread->instance()->loadQuickMessages();
    $quick->update(['is_active' => false]);

    $thread->call('sendQuickMessage', $quick->id)
        ->assertNotified('Esta mensagem rápida não está mais disponível');

    expect(($this->sent)())->toHaveCount(0);
    Queue::assertNothingPushed();
});

it('refuses images outside the window like attachments', function () {
    $quick = QuickMessage::factory()->withImages(1)->create();
    $thread = ($this->thread)();
    $this->conversation->update(['last_inbound_at' => now()->subDays(2)]);

    $thread->call('sendQuickMessage', $quick->id)
        ->assertNotified(SendAgentMedia::OUTSIDE_WINDOW);

    expect(($this->sent)())->toHaveCount(0);
    Queue::assertNothingPushed();
});

it('keeps the typed text when sending a quick message with images', function () {
    $quick = QuickMessage::factory()->withImages(1)->create();

    ($this->thread)()
        ->set('body', 'rascunho')
        ->call('sendQuickMessage', $quick->id)
        ->assertSet('body', 'rascunho');

    expect(($this->sent)())->toHaveCount(1);
});
