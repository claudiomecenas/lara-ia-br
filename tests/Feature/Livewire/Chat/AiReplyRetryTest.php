<?php

use App\Enums\DeliveryStatus;
use App\Jobs\DeliverWhatsappMessage;
use App\Livewire\Chat\ConversationThread;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\WhatsappNumber;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    Queue::fake();
    fakeWhatsapp();
    loginAsAttendant();
    $this->number = WhatsappNumber::factory()->default()->create();
    $this->sdr = Stage::factory()->handledByAi()->create();
    $this->conversation = Conversation::factory()->for($this->sdr)->withWindowOpen($this->number)->create();
    $this->reply = fn (array $attributes = [], ?Conversation $conversation = null): Message => Message::factory()
        ->for($conversation ?? $this->conversation)
        ->ai('Zeta')
        ->create($attributes);
    $this->thread = fn (?Conversation $conversation = null) => Livewire::test(ConversationThread::class, ['conversationId' => ($conversation ?? $this->conversation)->id]);
});

it('shows where the reply of the AI is', function (string $status, string $label) {
    ($this->reply)(['delivery_status' => $status]);

    ($this->thread)()
        ->assertSeeHtml('data-delivery="'.$status.'"')
        ->assertSeeHtml('aria-label="'.$label.'"');
})->with([['pending', 'Enviando'], ['delivered', 'Entregue'], ['failed', 'Falhou']]);

it('shows no mark on a reply recorded without a delivery', function () {
    ($this->reply)(['delivery_status' => null]);

    ($this->thread)()->assertDontSeeHtml('data-delivery=');
});

it('lets an attendant send a failed reply again while the AI still attends', function () {
    $failed = ($this->reply)(['delivery_status' => 'failed', 'delivery_error' => 'Este número não recebe mensagens pelo WhatsApp']);

    ($this->thread)()
        ->assertSee('Este número não recebe mensagens pelo WhatsApp')
        ->assertSee('Tentar de novo')
        ->call('retryDelivery', $failed->id)
        ->assertDontSee('Tentar de novo');

    expect($failed->fresh()->delivery_status)->toBe(DeliveryStatus::Pending);
    Queue::assertPushed(DeliverWhatsappMessage::class, fn (DeliverWhatsappMessage $job): bool => $job->messageId === $failed->id);
});

it('explains the failure without offering to send again in a closed conversation', function () {
    $closed = Conversation::factory()->for($this->sdr)->withWindowOpen($this->number)->closed()->create();
    ($this->reply)(['delivery_status' => 'failed', 'delivery_error' => 'A Meta recusou'], $closed);

    ($this->thread)($closed)->assertSee('A Meta recusou')->assertDontSee('Tentar de novo');
});
