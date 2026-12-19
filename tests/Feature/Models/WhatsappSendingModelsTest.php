<?php

use App\Enums\DeliveryStatus;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Models\WhatsappNumber;
use App\Models\WhatsappTemplate;
use App\Support\WhatsappBackfill;
use Carbon\CarbonImmutable;

it('stores the phone of a number in canonical form and refuses an invalid one', function () {
    $number = WhatsappNumber::factory()->create(['phone' => '(11) 99999-0001']);

    expect($number->phone)->toBe('+5511999990001')
        ->and($number->formattedPhone())->toBe('+55 (11) 99999-0001');

    expect(fn () => WhatsappNumber::factory()->create(['phone' => '123']))->toThrow(InvalidArgumentException::class);
});

it('keeps a single default number', function () {
    $first = WhatsappNumber::factory()->default()->create();
    $second = WhatsappNumber::factory()->default()->create();

    expect($first->fresh()->is_default)->toBeFalse()
        ->and($second->fresh()->is_default)->toBeTrue()
        ->and(WhatsappNumber::default()?->id)->toBe($second->id);
});

it('has no default while the default number is inactive', function () {
    WhatsappNumber::factory()->default()->inactive()->create();

    expect(WhatsappNumber::default())->toBeNull();
});

it('finds a number by its Meta id', function () {
    $number = WhatsappNumber::factory()->create(['phone_number_id' => '100000000000001']);

    expect(WhatsappNumber::findByPhoneNumberId('100000000000001')?->id)->toBe($number->id)
        ->and(WhatsappNumber::findByPhoneNumberId('999'))->toBeNull();
});

it('sends by the number of the conversation, or by the default one', function () {
    $default = WhatsappNumber::factory()->default()->create();
    $other = WhatsappNumber::factory()->create();
    $inactive = WhatsappNumber::factory()->inactive()->create();

    $own = Conversation::factory()->create(['whatsapp_number_id' => $other->id]);
    $none = Conversation::factory()->create();
    $onInactive = Conversation::factory()->create(['whatsapp_number_id' => $inactive->id]);

    expect($own->sendingNumber()?->id)->toBe($other->id)
        ->and($none->sendingNumber()?->id)->toBe($default->id)
        ->and($onInactive->sendingNumber()?->id)->toBe($default->id);

    $default->update(['is_active' => false]);

    expect($none->fresh()->sendingNumber())->toBeNull();
});

it('opens the 24 hour window from the last message of the client', function (?string $lastInbound, bool $open) {
    CarbonImmutable::setTestNow('2026-11-10 15:00:00');
    $conversation = Conversation::factory()->create(['last_inbound_at' => $lastInbound]);

    expect($conversation->whatsappWindowOpen())->toBe($open);

    CarbonImmutable::setTestNow();
})->with([
    'never wrote' => [null, false],
    'one hour ago' => ['2026-11-10 14:00:00', true],
    '23h59 ago' => ['2026-11-09 15:01:00', true],
    'exactly 24h ago' => ['2026-11-09 15:00:00', false],
    '24h01 ago' => ['2026-11-09 14:59:00', false],
]);

it('tells when the window ends', function () {
    $conversation = Conversation::factory()->create(['last_inbound_at' => '2026-11-10 14:00:00']);

    expect($conversation->whatsappWindowEndsAt()?->toDateTimeString())->toBe('2026-11-11 14:00:00')
        ->and(Conversation::factory()->create()->whatsappWindowEndsAt())->toBeNull();
});

it('renders a template with the first name of the contact', function () {
    $number = WhatsappNumber::factory()->create();
    $named = WhatsappTemplate::factory()->for($number, 'number')->withContactName()->create(['body' => 'Olá, {{1}}! Podemos continuar?']);
    $plain = WhatsappTemplate::factory()->for($number, 'number')->create(['body' => 'Olá! Podemos continuar?']);
    $contact = Contact::factory()->create(['name' => 'Marina Exemplo Silva']);
    $placeholder = Contact::factory()->create(['phone' => '+5511999990002', 'name' => '+55 (11) 99999-0002']);

    expect($named->renderFor($contact))->toBe('Olá, Marina! Podemos continuar?')
        ->and($named->bodyParametersFor($contact))->toBe(['Marina'])
        ->and($named->renderFor($placeholder))->toBe('Olá, cliente! Podemos continuar?')
        ->and($named->bodyParametersFor($placeholder))->toBe(['cliente'])
        ->and($plain->renderFor($contact))->toBe('Olá! Podemos continuar?')
        ->and($plain->bodyParametersFor($contact))->toBe([]);
});

it('only lets a delivery status move forward', function (DeliveryStatus $from, DeliveryStatus $to, bool $allowed) {
    expect($from->canBecome($to))->toBe($allowed);
})->with([
    [DeliveryStatus::Pending, DeliveryStatus::Sent, true],
    [DeliveryStatus::Pending, DeliveryStatus::Delivered, true],
    [DeliveryStatus::Sent, DeliveryStatus::Delivered, true],
    [DeliveryStatus::Sent, DeliveryStatus::Read, true],
    [DeliveryStatus::Delivered, DeliveryStatus::Read, true],
    [DeliveryStatus::Delivered, DeliveryStatus::Sent, false],
    [DeliveryStatus::Read, DeliveryStatus::Delivered, false],
    [DeliveryStatus::Sent, DeliveryStatus::Sent, false],
    [DeliveryStatus::Sent, DeliveryStatus::Failed, true],
    [DeliveryStatus::Delivered, DeliveryStatus::Failed, true],
    [DeliveryStatus::Read, DeliveryStatus::Failed, false],
    [DeliveryStatus::Failed, DeliveryStatus::Sent, false],
    [DeliveryStatus::Failed, DeliveryStatus::Failed, false],
]);

it('labels the delivery statuses and casts them on the message', function () {
    $message = Message::factory()->create(['type' => 'outbound', 'delivery_status' => 'failed', 'delivery_error' => 'Fora da janela']);

    expect($message->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($message->fresh()->isDeliveryFailed())->toBeTrue()
        ->and(Message::factory()->create()->fresh()->delivery_status)->toBeNull()
        ->and(array_map(fn (DeliveryStatus $status): string => $status->label(), DeliveryStatus::cases()))
        ->toBe(['Enviando', 'Enviada', 'Entregue', 'Lida', 'Falhou']);
});

it('fills the last inbound date of the open conversations that already existed', function () {
    $open = Conversation::factory()->create();
    Message::factory()->for($open)->create(['created_at' => '2026-11-09 10:00:00']);
    Message::factory()->for($open)->create(['created_at' => '2026-11-10 12:30:00']);
    Message::factory()->for($open)->create(['type' => 'outbound', 'created_at' => '2026-11-10 13:00:00']);
    $silent = Conversation::factory()->create();
    $closed = Conversation::factory()->closed()->create();
    Message::factory()->for($closed)->create();
    $legacy = Conversation::factory()->legacy()->create();
    Message::factory()->for($legacy)->create();
    $simulated = Conversation::factory()->simulation()->for(Contact::factory()->simulation())->create();
    Message::factory()->for($simulated)->create();

    expect(WhatsappBackfill::lastInboundAt())->toBe(1)
        ->and($open->fresh()->last_inbound_at?->toDateTimeString())->toBe('2026-11-10 12:30:00')
        ->and($silent->fresh()->last_inbound_at)->toBeNull()
        ->and($closed->fresh()->last_inbound_at)->toBeNull()
        ->and(Conversation::legacyOnly()->findOrFail($legacy->id)->last_inbound_at)->toBeNull()
        ->and(Conversation::withSimulations()->findOrFail($simulated->id)->last_inbound_at)->toBeNull()
        ->and(WhatsappBackfill::lastInboundAt())->toBe(0);
});

it('renders a template with the first names of the contact and of who sends it', function () {
    $template = WhatsappTemplate::factory()->withContactName()->create([
        'body' => 'Olá {{1}}, tudo bem? Sou {{2}} da Seu Transfer. Consegue falar comigo?',
        'uses_attendant_name' => true,
    ]);
    $contact = Contact::factory()->create(['name' => 'Maria Exemplo']);
    $attendant = User::factory()->create(['name' => 'Claudio CEO da Seu Transfer']);

    expect($template->renderFor($contact, $attendant))->toBe('Olá Maria, tudo bem? Sou Claudio da Seu Transfer. Consegue falar comigo?')
        ->and($template->bodyParametersFor($contact, $attendant))->toBe(['Maria', 'Claudio'])
        ->and($template->renderFor($contact))->toBe('Olá Maria, tudo bem? Sou Seu Transfer da Seu Transfer. Consegue falar comigo?')
        ->and($template->bodyParametersFor($contact))->toBe(['Maria', 'Seu Transfer']);
});

describe('the window of each number', function () {
    beforeEach(function () {
        CarbonImmutable::setTestNow('2026-11-13 14:00:00');
        $this->main = WhatsappNumber::factory()->default()->create(['label' => 'Principal']);
        $this->campaigns = WhatsappNumber::factory()->create(['label' => 'Campanhas', 'phone' => '+5511999990777']);
        $this->contact = Contact::factory()->create();
        $this->conversation = Conversation::factory()->for($this->contact)->create(['whatsapp_number_id' => $this->main->id]);
        $this->inbound = fn (Conversation $conversation, ?WhatsappNumber $number, string $at, string $type = 'inbound'): Message => Message::factory()
            ->for($conversation)
            ->create(['type' => $type, 'whatsapp_number_id' => $number?->id, 'created_at' => $at]);
    });

    afterEach(fn () => CarbonImmutable::setTestNow());

    it('takes the last message of the client by that number', function () {
        ($this->inbound)($this->conversation, $this->campaigns, '2026-11-13 09:00:00');
        ($this->inbound)($this->conversation, $this->campaigns, '2026-11-13 11:00:00');
        ($this->inbound)($this->conversation, $this->main, '2026-11-13 13:00:00');

        expect($this->conversation->lastInboundAtOn($this->campaigns)?->toDateTimeString())->toBe('2026-11-13 11:00:00')
            ->and($this->conversation->lastInboundAtOn($this->main)?->toDateTimeString())->toBe('2026-11-13 13:00:00');
    });

    it('ignores the messages of the team and those without a number', function () {
        ($this->inbound)($this->conversation, $this->campaigns, '2026-11-13 12:00:00', 'outbound');
        ($this->inbound)($this->conversation, null, '2026-11-13 12:30:00');

        expect($this->conversation->lastInboundAtOn($this->campaigns))->toBeNull();
    });

    it('counts an earlier conversation of the contact and no other contact', function () {
        $earlier = Conversation::factory()->for($this->contact)->closed()->create();
        ($this->inbound)($earlier, $this->campaigns, '2026-11-13 08:00:00');
        $stranger = Conversation::factory()->create();
        ($this->inbound)($stranger, $this->campaigns, '2026-11-13 12:00:00');

        expect($this->conversation->lastInboundAtOn($this->campaigns)?->toDateTimeString())->toBe('2026-11-13 08:00:00');
    });
});

it('gives the last message of the contact by every number at once', function () {
    $main = WhatsappNumber::factory()->default()->create();
    $campaigns = WhatsappNumber::factory()->create(['phone' => '+5511999990777']);
    $conversation = Conversation::factory()->create();
    Message::factory()->for($conversation)->create(['whatsapp_number_id' => $main->id, 'created_at' => '2026-11-13 09:00:00']);
    Message::factory()->for($conversation)->create(['whatsapp_number_id' => $main->id, 'created_at' => '2026-11-13 10:00:00']);
    Message::factory()->for($conversation)->create(['whatsapp_number_id' => $campaigns->id, 'created_at' => '2026-11-13 11:00:00']);
    Message::factory()->for($conversation)->create(['whatsapp_number_id' => null, 'created_at' => '2026-11-13 12:00:00']);

    $byNumber = array_map(fn (CarbonImmutable $at): string => $at->toDateTimeString(), $conversation->lastInboundAtByNumber());
    ksort($byNumber);

    expect($byNumber)->toBe([$main->id => '2026-11-13 10:00:00', $campaigns->id => '2026-11-13 11:00:00']);
});

it('ignores the JetSales number that is not the primary phone', function () {
    $contact = Contact::factory()->create(['phone' => '+5567991110000', 'wa_id' => null,
        'jetsales_data' => [['number' => '5511988880000']]]);

    expect($contact->whatsappRecipient())->toBe('5567991110000');
});

it('keeps using the JetSales number when it is the primary phone', function () {
    $contact = Contact::factory()->create(['phone' => '+5511988880000', 'wa_id' => null,
        'jetsales_data' => [['number' => '551188880000']]]);

    expect($contact->whatsappRecipient())->toBe('551188880000');
});

it('does not count for the window a message received before the cutoff of the contact', function () {
    CarbonImmutable::setTestNow('2026-11-13 14:00:00');
    $number = WhatsappNumber::factory()->default()->create();
    $contact = Contact::factory()->create();
    $conversation = Conversation::factory()->for($contact)->create(['whatsapp_number_id' => $number->id]);
    Message::factory()->for($conversation)->create(['whatsapp_number_id' => $number->id, 'created_at' => '2026-11-13 12:00:00']);
    $contact->forceFill(['inbound_cutoff_at' => '2026-11-13 13:00:00'])->save();
    $conversation = $conversation->fresh();

    expect($conversation->lastInboundAtOn($number))->toBeNull()
        ->and($conversation->lastInboundAtByNumber())->toBe([]);

    Message::factory()->for($conversation)->create(['whatsapp_number_id' => $number->id, 'created_at' => '2026-11-13 13:30:00']);

    expect($conversation->lastInboundAtOn($number)?->toDateTimeString())->toBe('2026-11-13 13:30:00')
        ->and(array_keys($conversation->lastInboundAtByNumber()))->toBe([$number->id]);

    CarbonImmutable::setTestNow();
});
