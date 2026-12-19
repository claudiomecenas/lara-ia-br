<?php

use App\Actions\Atendimento\SwitchConversationNumber;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;
use App\Models\WhatsappNumber;
use App\Models\WhatsappTemplate;
use App\Services\Whatsapp\WhatsappCloudApi;
use Tests\Support\FakeWhatsappCloudApi;

beforeEach(function () {
    fakeWhatsapp();
    $this->main = WhatsappNumber::factory()->default()->create(['label' => 'Principal', 'phone' => '+5511999990100']);
    $this->campaigns = WhatsappNumber::factory()->create(['label' => 'Campanhas', 'phone' => '+5511999990200']);
    WhatsappTemplate::factory()->for($this->campaigns, 'number')->create();
    $this->stage = Stage::factory()->create();
    $this->user = User::factory()->create(['name' => 'Ingrid']);
    $this->owner = User::factory()->create();
    $this->contact = Contact::factory()->create();
    $this->conversation = Conversation::factory()->for($this->contact)->for($this->stage)->assignedTo($this->owner)
        ->create(['whatsapp_number_id' => $this->main->id, 'last_inbound_at' => now()->subMinutes(5)]);
    $this->wroteTo = fn (WhatsappNumber $number, DateTimeInterface $at): Message => Message::factory()->for($this->conversation)
        ->create(['whatsapp_number_id' => $number->id, 'created_at' => $at]);
    $this->switch = fn (?Conversation $conversation = null, ?WhatsappNumber $number = null) => app(SwitchConversationNumber::class)
        ->handle($conversation ?? $this->conversation, $this->user, $number ?? $this->campaigns);
});

it('moves the conversation and opens the window when the client wrote to that number lately', function () {
    $wroteAt = now()->subHours(2)->startOfSecond();
    ($this->wroteTo)($this->campaigns, $wroteAt);

    ($this->switch)();

    $this->conversation->refresh();

    expect($this->conversation->whatsapp_number_id)->toBe($this->campaigns->id)
        ->and($this->conversation->last_inbound_at?->equalTo($wroteAt))->toBeTrue()
        ->and($this->conversation->whatsappWindowOpen())->toBeTrue()
        ->and($this->conversation->messages()->where('type', MessageType::Event)->pluck('body')->all())
        ->toBe(['Ingrid passou a conversa para o número Campanhas (+55 (11) 99999-0200)']);
});

it('leaves the window closed when the client wrote to that number long ago or never', function (?int $hoursAgo) {
    if ($hoursAgo !== null) {
        ($this->wroteTo)($this->campaigns, now()->subHours($hoursAgo));
    }

    ($this->switch)();

    $this->conversation->refresh();

    expect($this->conversation->whatsapp_number_id)->toBe($this->campaigns->id)
        ->and($this->conversation->whatsappWindowOpen())->toBeFalse()
        ->and($this->conversation->last_inbound_at === null)->toBe($hoursAgo === null);
})->with(['30 hours ago' => [30], 'never' => [null]]);

it('moves a conversation without a number of its own away from the default', function () {
    $this->conversation->update(['whatsapp_number_id' => null]);

    ($this->switch)();

    expect($this->conversation->fresh()->whatsapp_number_id)->toBe($this->campaigns->id);
});

it('keeps the assignee and the stage', function () {
    ($this->switch)();

    $this->conversation->refresh();

    expect($this->conversation->assigned_user_id)->toBe($this->owner->id)
        ->and($this->conversation->stage_id)->toBe($this->stage->id);
});

it('refuses while WhatsApp is not configured', function () {
    app()->instance(WhatsappCloudApi::class, FakeWhatsappCloudApi::sending()->unconfigured());

    expect(fn () => ($this->switch)())->toThrow(ConversationActionNotAllowed::class, 'WhatsApp não configurado neste ambiente');
    expect($this->conversation->fresh()->whatsapp_number_id)->toBe($this->main->id);
});

it('refuses a closed conversation and one with the ai', function () {
    $closed = Conversation::factory()->closed()->create();
    $withAi = Conversation::factory()->for(Stage::factory()->handledByAi())->create();

    foreach ([$closed, $withAi] as $conversation) {
        expect(fn () => ($this->switch)($conversation))->toThrow(ConversationActionNotAllowed::class, 'Esta conversa não aceita mensagens');
        expect($conversation->fresh()->whatsapp_number_id)->toBeNull();
    }
});

it('refuses a simulated conversation', function () {
    $simulated = Conversation::factory()->simulation()->for(Contact::factory()->simulation())->assignedTo($this->user)->create();

    expect(fn () => ($this->switch)($simulated))->toThrow(ConversationActionNotAllowed::class, 'Simulações não enviam mensagens pelo WhatsApp');
});

it('refuses an inactive number', function () {
    $this->campaigns->update(['is_active' => false]);

    expect(fn () => ($this->switch)())->toThrow(ConversationActionNotAllowed::class, 'Este número está desativado');
    expect($this->conversation->fresh()->whatsapp_number_id)->toBe($this->main->id);
});

it('refuses the number the conversation already goes out by', function (bool $ownNumber) {
    $this->conversation->update(['whatsapp_number_id' => $ownNumber ? $this->main->id : null]);

    expect(fn () => ($this->switch)(number: $this->main))->toThrow(ConversationActionNotAllowed::class, 'A conversa já está neste número');
    expect($this->conversation->messages()->where('type', MessageType::Event)->exists())->toBeFalse();
})->with(['its own number' => [true], 'the default one' => [false]]);

it('refuses a number with the window closed and no re-engagement message', function () {
    $sales = WhatsappNumber::factory()->create(['label' => 'Vendas', 'phone' => '+5511999990300']);
    WhatsappTemplate::factory()->for($sales, 'number')->inactive()->create();

    expect(fn () => ($this->switch)(number: $sales))->toThrow(ConversationActionNotAllowed::class, 'Este número não tem como falar com o cliente agora');

    ($this->wroteTo)($sales, now()->subHour());
    ($this->switch)(number: $sales);

    expect($this->conversation->fresh()->whatsapp_number_id)->toBe($sales->id);
});

it('tells whether a number can talk to the client now', function () {
    $sales = WhatsappNumber::factory()->create(['phone' => '+5511999990300']);

    expect(SwitchConversationNumber::canTalkBy($this->conversation, $this->campaigns))->toBeTrue()
        ->and(SwitchConversationNumber::canTalkBy($this->conversation, $sales))->toBeFalse();

    ($this->wroteTo)($sales, now()->subHours(23));

    expect(SwitchConversationNumber::canTalkBy($this->conversation, $sales))->toBeTrue();
});
