<?php

use App\Actions\Atendimento\RecordWhatsappStatuses;
use App\Enums\DeliveryStatus;
use App\Events\ConversationChanged;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->message = Message::factory()->create(['type' => 'outbound', 'wamid' => 'wamid.enviada', 'delivery_status' => 'sent']);
    $this->record = fn (array ...$statuses): int => app(RecordWhatsappStatuses::class)->handle($statuses);
});

it('moves the message forward as Meta reports it', function () {
    expect(($this->record)(['id' => 'wamid.enviada', 'status' => 'delivered', 'timestamp' => '1794322800']))->toBe(1)
        ->and($this->message->fresh()->delivery_status)->toBe(DeliveryStatus::Delivered)
        ->and($this->message->fresh()->meta['delivery']['delivered_at'])->toBe('2026-11-10T15:00:00+00:00');

    expect(($this->record)(['id' => 'wamid.enviada', 'status' => 'read', 'timestamp' => '1794322860']))->toBe(1)
        ->and($this->message->fresh()->delivery_status)->toBe(DeliveryStatus::Read)
        ->and($this->message->fresh()->meta['delivery'])->toMatchArray([
            'delivered_at' => '2026-11-10T15:00:00+00:00',
            'read_at' => '2026-11-10T15:01:00+00:00',
        ]);
});

it('never moves a message backwards and ignores repeated statuses', function (string $current, string $reported, string $expected, int $changed) {
    $this->message->update(['delivery_status' => $current]);

    expect(($this->record)(['id' => 'wamid.enviada', 'status' => $reported, 'timestamp' => '1794322800']))->toBe($changed)
        ->and($this->message->fresh()->delivery_status?->value)->toBe($expected);
})->with([
    'read then delivered' => ['read', 'delivered', 'read', 0],
    'delivered then sent' => ['delivered', 'sent', 'delivered', 0],
    'delivered twice' => ['delivered', 'delivered', 'delivered', 0],
    'pending straight to delivered' => ['pending', 'delivered', 'delivered', 1],
    'sent straight to read' => ['sent', 'read', 'read', 1],
    'failed after sent' => ['sent', 'failed', 'failed', 1],
    'failed after delivered' => ['delivered', 'failed', 'failed', 1],
    'failed after read is ignored' => ['read', 'failed', 'read', 0],
    'nothing leaves failed' => ['failed', 'delivered', 'failed', 0],
]);

it('stores why Meta failed the message, in Portuguese when it knows the code', function () {
    ($this->record)(['id' => 'wamid.enviada', 'status' => 'failed', 'timestamp' => '1794322800', 'errors' => [['code' => 131047, 'title' => 'Re-engagement message', 'message' => 'More than 24 hours have passed']]]);

    expect($this->message->fresh()->delivery_error)->toBe('Fora da janela de 24 horas: envie uma mensagem de retomada');

    $other = Message::factory()->create(['type' => 'outbound', 'wamid' => 'wamid.outra', 'delivery_status' => 'sent']);
    ($this->record)(['id' => 'wamid.outra', 'status' => 'failed', 'errors' => [['code' => 555, 'title' => 'Some new error']]]);

    expect($other->fresh()->delivery_error)->toBe('Some new error')
        ->and($other->fresh()->delivery_status)->toBe(DeliveryStatus::Failed);
});

it('ignores what it does not know: other messages, other statuses, broken items', function () {
    expect(($this->record)(
        ['id' => 'wamid.desconhecida', 'status' => 'delivered'],
        ['id' => 'wamid.enviada', 'status' => 'deleted'],
        ['status' => 'read'],
        ['id' => ['x'], 'status' => 'read'],
    ))->toBe(0)
        ->and($this->message->fresh()->delivery_status)->toBe(DeliveryStatus::Sent);
});

it('applies several statuses of one event in the order they came', function () {
    $second = Message::factory()->create(['type' => 'outbound', 'wamid' => 'wamid.segunda', 'delivery_status' => 'sent']);

    expect(($this->record)(
        ['id' => 'wamid.enviada', 'status' => 'delivered'],
        ['id' => 'wamid.enviada', 'status' => 'read'],
        ['id' => 'wamid.segunda', 'status' => 'delivered'],
    ))->toBe(3)
        ->and($this->message->fresh()->delivery_status)->toBe(DeliveryStatus::Read)
        ->and($second->fresh()->delivery_status)->toBe(DeliveryStatus::Delivered);
});

it('tells the screens only when something changed', function () {
    Event::fake([ConversationChanged::class]);

    ($this->record)(['id' => 'wamid.desconhecida', 'status' => 'delivered']);
    Event::assertNotDispatched(ConversationChanged::class);

    ($this->record)(['id' => 'wamid.enviada', 'status' => 'delivered']);
    Event::assertDispatched(ConversationChanged::class);
});

it('leaves without a delivery status the AI messages the panel did not send', function (string $reported) {
    $ai = Message::factory()->create(['type' => 'ai', 'wamid' => 'wamid.ia', 'delivery_status' => null]);

    expect(($this->record)(['id' => 'wamid.ia', 'status' => $reported, 'timestamp' => '1794322800']))->toBe(0)
        ->and($ai->refresh()->delivery_status)->toBeNull();
})->with(['delivered', 'read', 'failed']);

it('moves forward a reply of the AI the panel sent', function () {
    $ai = Message::factory()->create(['type' => 'ai', 'wamid' => 'wamid.ia', 'delivery_status' => 'sent']);

    expect(($this->record)(['id' => 'wamid.ia', 'status' => 'delivered', 'timestamp' => '1794322800']))->toBe(1)
        ->and($ai->fresh()->delivery_status)->toBe(DeliveryStatus::Delivered);
});

it('leaves the lead waiting for the AI again when Meta fails her reply afterwards', function () {
    $this->travelTo('2026-11-23 12:00:00');
    $conversation = Conversation::factory()->for(Stage::factory()->handledByAi())->create();
    $ai = Message::factory()->for($conversation)->create(['type' => 'ai', 'wamid' => 'wamid.ia', 'delivery_status' => 'sent']);

    ($this->record)(['id' => 'wamid.ia', 'status' => 'failed', 'errors' => [['code' => 131026]]]);

    expect($ai->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($conversation->fresh()->awaiting_reply_since?->toDateTimeString())->toBe('2026-11-23 12:00:00');
});
