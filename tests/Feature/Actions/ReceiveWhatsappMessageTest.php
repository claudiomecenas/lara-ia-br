<?php

use App\Actions\Atendimento\ReceiveWhatsappMessage;
use App\Actions\Atendimento\SendTemplateMessage;
use App\Enums\ContactPhoneKind;
use App\Enums\ContactSource;
use App\Enums\InboundStatus;
use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Enums\UserRole;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Jobs\ProcessInboundMedia;
use App\Mail\RefusedWhatsappNumberMail;
use App\Models\Contact;
use App\Models\ContactPhone;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;
use App\Models\WhatsappNumber;
use App\Models\WhatsappTemplate;
use App\Support\InboundWhatsappMessage;
use App\Support\InitialContent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    $this->sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    $this->atendimento = Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
});

/**
 * @param  array<string, mixed>  $overrides
 */
function inbound(array $overrides = [], ?string $profileName = 'Mariana', string $from = '5511999990000'): InboundWhatsappMessage
{
    $message = ['from' => $from, 'id' => 'wamid.'.fake()->unique()->uuid(), 'type' => 'text', 'text' => ['body' => 'Oi, Zeta!'], ...$overrides];
    $contacts = $profileName === null ? [] : [['wa_id' => $from, 'profile' => ['name' => $profileName]]];

    return InboundWhatsappMessage::fromMeta($message, $contacts);
}

it('creates the contact and a conversation in the ai stage for a first message', function () {
    $result = app(ReceiveWhatsappMessage::class)->handle(inbound());

    expect($result->status)->toBe(InboundStatus::Recorded)
        ->and($result->conversation?->stage_id)->toBe($this->sdr->id)
        ->and($result->conversation?->contact->name)->toBe('Mariana')
        ->and($result->conversation?->contact->phone)->toBe('+5511999990000')
        ->and($result->conversation?->contact->source)->toBe(ContactSource::Whatsapp)
        ->and($result->conversation?->contact->uf)->toBe('SP')
        ->and($result->message?->body)->toBe('Oi, Zeta!')
        ->and($result->message?->wamid)->toStartWith('wamid.')
        ->and(Conversation::previousOf($result->conversation)->exists())->toBeFalse()
        ->and($result->conversation?->messages()->count())->toBe(2); // evento "Conversa aberta" + mensagem
});

it('matches an existing contact when the wa_id comes without the ninth digit', function () {
    $contact = Contact::factory()->create(['phone' => '+5511987654321', 'name' => 'Rafael']);

    $result = app(ReceiveWhatsappMessage::class)->handle(inbound(from: '551187654321', profileName: 'Outro Nome'));

    expect(Contact::query()->count())->toBe(1)
        ->and($result->conversation?->contact_id)->toBe($contact->id)
        ->and($contact->refresh()->name)->toBe('Rafael');
});

it('names the contact with the formatted phone when there is no profile', function () {
    $result = app(ReceiveWhatsappMessage::class)->handle(inbound(profileName: null));

    expect($result->conversation?->contact->name)->toBe('+55 (11) 99999-0000');
});

it('reuses the open conversation of the contact', function () {
    $first = app(ReceiveWhatsappMessage::class)->handle(inbound());
    $second = app(ReceiveWhatsappMessage::class)->handle(inbound(['text' => ['body' => 'Ainda aí?']]));

    expect($second->conversation?->id)->toBe($first->conversation?->id)
        ->and(Conversation::query()->count())->toBe(1)
        ->and($second->conversation?->refresh()->unread_count)->toBe(2);
});

it('opens a new conversation for a contact whose conversations are all closed', function () {
    $contact = Contact::factory()->create(['phone' => '+5511999990000']);
    $closed = Conversation::factory()->for($contact)->closed()->create();

    $result = app(ReceiveWhatsappMessage::class)->handle(inbound());

    expect($result->conversation?->id)->not->toBe($closed->id)
        ->and($result->conversation?->isOpen())->toBeTrue()
        ->and($closed->refresh()->isOpen())->toBeFalse()
        ->and(Conversation::previousOf($result->conversation)->pluck('id')->all())->toBe([$closed->id]);
});

it('falls back to the first human stage without an ai stage', function () {
    $this->sdr->update(['is_active' => false]);

    $result = app(ReceiveWhatsappMessage::class)->handle(inbound());

    expect($result->conversation?->stage_id)->toBe($this->atendimento->id);
});

it('refuses when there is no active stage at all', function () {
    Stage::query()->update(['is_active' => false]);

    app(ReceiveWhatsappMessage::class)->handle(inbound());
})->throws(ConversationActionNotAllowed::class, 'Nenhuma etapa ativa para receber a conversa');

it('answers duplicate for a wamid already recorded, without recording again', function () {
    $first = app(ReceiveWhatsappMessage::class)->handle($inbound = inbound());
    $second = app(ReceiveWhatsappMessage::class)->handle($inbound);

    expect($second->status)->toBe(InboundStatus::Duplicate)
        ->and($second->message?->id)->toBe($first->message?->id)
        ->and($second->conversation?->id)->toBe($first->conversation?->id)
        ->and(Message::query()->where('wamid', $inbound->wamid)->count())->toBe(1)
        ->and($first->conversation?->refresh()->unread_count)->toBe(1);
});

it('ignores reactions without touching the database', function () {
    $result = app(ReceiveWhatsappMessage::class)->handle(inbound(['type' => 'reaction', 'reaction' => ['emoji' => '👍', 'message_id' => 'wamid.x']]));

    expect($result->status)->toBe(InboundStatus::Ignored)
        ->and($result->conversation)->toBeNull()
        ->and(Contact::query()->count())->toBe(0);
});

it('rejects phones it cannot normalize', function () {
    $result = app(ReceiveWhatsappMessage::class)->handle(inbound(from: '123'));

    expect($result->status)->toBe(InboundStatus::Invalid)
        ->and($result->error)->toBe('Telefone não reconhecido: 123')
        ->and(Contact::query()->count())->toBe(0);
});

it('records media kinds and dispatches the download job only for them', function (array $payload, MessageKind $kind, bool $downloads) {
    $result = app(ReceiveWhatsappMessage::class)->handle(inbound($payload));

    expect($result->message?->kind)->toBe($kind);

    if ($downloads) {
        Queue::assertPushed(ProcessInboundMedia::class, fn (ProcessInboundMedia $job): bool => $job->messageId === $result->message?->id && $job->queue === 'media');
    } else {
        Queue::assertNotPushed(ProcessInboundMedia::class);
    }
})->with([
    'audio' => [['type' => 'audio', 'audio' => ['id' => 'm-1', 'mime_type' => 'audio/ogg']], MessageKind::Audio, true],
    'image' => [['type' => 'image', 'image' => ['id' => 'm-2', 'mime_type' => 'image/jpeg']], MessageKind::Image, true],
    'document' => [['type' => 'document', 'document' => ['id' => 'm-3', 'mime_type' => 'application/pdf', 'filename' => 'a.pdf']], MessageKind::Document, true],
    'sticker' => [['type' => 'sticker', 'sticker' => ['id' => 'm-4', 'mime_type' => 'image/webp']], MessageKind::Sticker, false],
    'location' => [['type' => 'location', 'location' => ['latitude' => -23.5, 'longitude' => -46.6]], MessageKind::Location, false],
    'text' => [[], MessageKind::Text, false],
    'contacts' => [['type' => 'contacts', 'contacts' => [['name' => ['formatted_name' => 'Fulano de Tal']]]], MessageKind::Contacts, false],
    'unsupported' => [['type' => 'interactive', 'interactive' => []], MessageKind::Unsupported, false],
]);

it('stores a shared contact as text inside the message and creates no contact for it', function () {
    app(ReceiveWhatsappMessage::class)->handle(inbound());
    $before = Contact::count();

    $result = app(ReceiveWhatsappMessage::class)->handle(inbound(['type' => 'contacts', 'contacts' => [[
        'name' => ['formatted_name' => 'Fulano de Tal'],
        'phones' => [['phone' => '+55 11 97777-0000']],
        'emails' => [['email' => 'fulano@exemplo.com.br']],
    ]]]));

    $message = $result->message;
    expect($message?->kind)->toBe(MessageKind::Contacts)
        ->and($message?->body)->toBe('Contato: Fulano de Tal, +55 (11) 97777-0000')
        ->and($message?->meta['contacts'][0]['phones'][0]['phone'])->toBe('+55 11 97777-0000')
        ->and(Contact::count())->toBe($before);
    Queue::assertNotPushed(ProcessInboundMedia::class);
});

it('does not dispatch the job for a duplicate audio', function () {
    $audio = inbound(['type' => 'audio', 'audio' => ['id' => 'm-1', 'mime_type' => 'audio/ogg']]);
    app(ReceiveWhatsappMessage::class)->handle($audio);
    app(ReceiveWhatsappMessage::class)->handle($audio);

    Queue::assertPushed(ProcessInboundMedia::class, 1);
});

it('serializes deliveries for the same phone with an advisory lock as the first statement of the transaction', function () {
    $statements = [];
    DB::listen(function (QueryExecuted $query) use (&$statements): void {
        $statements[] = ['sql' => $query->sql, 'level' => DB::transactionLevel()];
    });

    app(ReceiveWhatsappMessage::class)->handle(inbound());

    $lock = collect($statements)->search(fn (array $statement): bool => str_contains($statement['sql'], 'pg_advisory_xact_lock'));

    expect($lock)->not->toBeFalse()
        ->and($statements[$lock]['level'])->toBeGreaterThan(0)
        ->and(collect($statements)->take($lock)->filter(fn (array $statement): bool => $statement['level'] > 0 && ! str_starts_with($statement['sql'], 'savepoint'))->all())->toBe([]);
});

it('replaces a placeholder name with the WhatsApp profile name', function () {
    $contact = Contact::factory()->create(['phone' => '+5511999990000', 'name' => '+5511999990000']);

    app(ReceiveWhatsappMessage::class)->handle(inbound(profileName: 'Bruna Teixeira'));

    expect($contact->fresh()?->name)->toBe('Bruna Teixeira');
});

it('keeps a real name when the profile name differs', function () {
    $contact = Contact::factory()->create(['phone' => '+5511999990000', 'name' => 'Carlos']);

    app(ReceiveWhatsappMessage::class)->handle(inbound(profileName: 'Cacá'));

    expect($contact->fresh()?->name)->toBe('Carlos');
});

it('restores a trashed contact and opens a conversation for it', function () {
    $contact = Contact::factory()->create(['phone' => '+5511999990000', 'name' => 'Carlos']);
    $contact->delete();

    $result = app(ReceiveWhatsappMessage::class)->handle(inbound());

    expect($contact->fresh()?->deleted_at)->toBeNull()
        ->and($result->conversation?->contact_id)->toBe($contact->id)
        ->and($result->conversation?->isOpen())->toBeTrue()
        ->and(Contact::withTrashed()->count())->toBe(1);
});

it('restores and renames a trashed contact with a placeholder name in the same inbound', function () {
    $contact = Contact::factory()->create(['phone' => '+5511999990000', 'name' => '+5511999990000']);
    $contact->delete();

    app(ReceiveWhatsappMessage::class)->handle(inbound(profileName: 'Bruna Teixeira'));

    $fresh = Contact::query()->find($contact->id);
    expect($fresh?->name)->toBe('Bruna Teixeira')
        ->and(Contact::withTrashed()->count())->toBe(1);
});

it('records the number the client wrote to, opens the 24h window and keeps the Meta id of the contact', function () {
    CarbonImmutable::setTestNow('2026-11-10 15:00:00');
    $number = WhatsappNumber::factory()->default()->create(['phone_number_id' => '100000000000001']);

    $result = app(ReceiveWhatsappMessage::class)->handle(inbound(from: '551199990000'), '100000000000001');

    expect($result->status)->toBe(InboundStatus::Recorded)
        ->and($result->conversation?->whatsapp_number_id)->toBe($number->id)
        ->and($result->conversation?->last_inbound_at?->toDateTimeString())->toBe('2026-11-10 15:00:00')
        ->and($result->conversation?->whatsappWindowOpen())->toBeTrue()
        ->and($result->conversation?->contact->fresh()->wa_id)->toBe('551199990000')
        ->and($result->conversation?->contact->phone)->toBe('+5511999990000');

    CarbonImmutable::setTestNow();
});

it('moves the open conversation to the other number when the client writes there, with an event', function () {
    $first = WhatsappNumber::factory()->default()->create(['phone_number_id' => '100000000000001']);
    $second = WhatsappNumber::factory()->create(['label' => 'Campanhas', 'phone' => '+5511999990777', 'phone_number_id' => '100000000000002']);
    $receive = app(ReceiveWhatsappMessage::class);

    $opened = $receive->handle(inbound(), '100000000000001');
    $same = $receive->handle(inbound(), '100000000000001');

    expect(Message::query()->where('type', 'event')->where('body', 'like', 'Cliente passou a escrever%')->count())->toBe(0)
        ->and($same->conversation?->id)->toBe($opened->conversation?->id);

    $moved = $receive->handle(inbound(), '100000000000002');

    expect($moved->conversation?->id)->toBe($opened->conversation?->id)
        ->and($moved->conversation?->fresh()->whatsapp_number_id)->toBe($second->id)
        ->and(Conversation::query()->count())->toBe(1)
        ->and(Message::query()->where('type', 'event')->pluck('body')->all())
        ->toContain('Cliente passou a escrever pelo número Campanhas (+55 (11) 99999-0777)');
});

it('records on the message the number it arrived by', function () {
    WhatsappNumber::factory()->default()->create(['phone_number_id' => '100000000000001']);
    $campaigns = WhatsappNumber::factory()->create(['label' => 'Campanhas', 'phone' => '+5511999990777', 'phone_number_id' => '100000000000002']);

    $result = app(ReceiveWhatsappMessage::class)->handle(inbound(), '100000000000002');

    expect($result->message?->fresh()?->whatsapp_number_id)->toBe($campaigns->id);
});

it('records no number on a message whose event has none', function () {
    $result = app(ReceiveWhatsappMessage::class)->handle(inbound());

    expect($result->message?->fresh()?->whatsapp_number_id)->toBeNull();
});

it('gives a number to an open conversation that had none, without an event', function () {
    $number = WhatsappNumber::factory()->default()->create(['phone_number_id' => '100000000000001']);
    $contact = Contact::factory()->create(['phone' => '+5511999990000']);
    $conversation = Conversation::factory()->for($contact)->for($this->atendimento)->create();

    app(ReceiveWhatsappMessage::class)->handle(inbound(), '100000000000001');

    expect($conversation->fresh()->whatsapp_number_id)->toBe($number->id)
        ->and(Message::query()->where('type', 'event')->where('body', 'like', 'Cliente passou a escrever%')->count())->toBe(0);
});

it('refuses a message that arrived by a number that is not registered or is inactive', function (string $phoneNumberId) {
    WhatsappNumber::factory()->default()->create(['phone_number_id' => '100000000000001']);
    WhatsappNumber::factory()->inactive()->create(['phone_number_id' => '100000000000003']);

    $result = app(ReceiveWhatsappMessage::class)->handle(inbound(), $phoneNumberId);

    expect($result->status)->toBe(InboundStatus::Invalid)
        ->and($result->error)->toBe("Número não cadastrado: {$phoneNumberId}")
        ->and(Contact::query()->count())->toBe(0)
        ->and(Conversation::query()->count())->toBe(0)
        ->and(Message::query()->count())->toBe(0);
})->with(['100000000000009', '100000000000003']);

it('accepts every message while no number is registered, leaving the conversation without one', function () {
    $result = app(ReceiveWhatsappMessage::class)->handle(inbound(), '100000000000009');

    expect($result->status)->toBe(InboundStatus::Recorded)
        ->and($result->conversation?->whatsapp_number_id)->toBeNull()
        ->and($result->conversation?->last_inbound_at)->not->toBeNull()
        ->and($result->conversation?->contact->fresh()->wa_id)->toBe('5511999990000');
});

it('accepts a message without the receiving number even with numbers registered', function () {
    WhatsappNumber::factory()->default()->create(['phone_number_id' => '100000000000001']);

    $result = app(ReceiveWhatsappMessage::class)->handle(inbound());

    expect($result->status)->toBe(InboundStatus::Recorded)
        ->and($result->conversation?->whatsapp_number_id)->toBeNull()
        ->and($result->conversation?->last_inbound_at)->not->toBeNull();
});

it('does not move the window when Meta delivers the same message twice', function () {
    WhatsappNumber::factory()->default()->create(['phone_number_id' => '100000000000001']);
    $message = inbound();
    CarbonImmutable::setTestNow('2026-11-10 15:00:00');
    $first = app(ReceiveWhatsappMessage::class)->handle($message, '100000000000001');
    CarbonImmutable::setTestNow('2026-11-10 20:00:00');

    $again = app(ReceiveWhatsappMessage::class)->handle($message, '100000000000001');

    expect($again->status)->toBe(InboundStatus::Duplicate)
        ->and($first->conversation?->fresh()->last_inbound_at?->toDateTimeString())->toBe('2026-11-10 15:00:00');

    CarbonImmutable::setTestNow();
});

it('e-mails the administrators, once per window, when a message is refused for an unknown number', function () {
    Mail::fake();
    Cache::flush();
    app(InitialContent::class)->installPermissionsAndRoles();
    $admin = User::factory()->create();
    $admin->assignRole(UserRole::Administrator->value);
    User::factory()->create()->assignRole(UserRole::Attendant->value);
    WhatsappNumber::factory()->default()->create(['phone_number_id' => '100000000000001']);

    app(ReceiveWhatsappMessage::class)->handle(inbound(), '100000000000009');
    app(ReceiveWhatsappMessage::class)->handle(inbound(), '100000000000009');
    app(ReceiveWhatsappMessage::class)->handle(inbound(), '100000000000001');

    Mail::assertQueued(RefusedWhatsappNumberMail::class, 1);
    Mail::assertQueued(RefusedWhatsappNumberMail::class, fn (RefusedWhatsappNumberMail $mail): bool => $mail->hasTo($admin->email) && $mail->phoneNumberId === '100000000000009');
});

it('records the tap on a template button as a text message of the client', function () {
    $result = app(ReceiveWhatsappMessage::class)->handle(inbound(['type' => 'button', 'button' => ['text' => 'Agora', 'payload' => 'Agora'], 'text' => null]));

    expect($result->status)->toBe(InboundStatus::Recorded)
        ->and($result->message?->kind)->toBe(MessageKind::Text)
        ->and($result->message?->body)->toBe('Agora')
        ->and($result->conversation?->last_message_preview)->toBe('Agora');
});

describe('when the client quotes a message', function () {
    it('stores the quoted message of the open conversation', function () {
        $contact = Contact::factory()->create(['phone' => '+5511999990000']);
        $conversation = Conversation::factory()->for($contact)->for($this->atendimento)->create();
        $quoted = Message::factory()->for($conversation)->outbound(User::factory()->create())->withWamid('wamid.QUOTED')->create();

        $result = app(ReceiveWhatsappMessage::class)->handle(inbound(['context' => ['id' => 'wamid.QUOTED']]));

        expect($result->status)->toBe(InboundStatus::Recorded)
            ->and($result->message?->reply_to_message_id)->toBe($quoted->id);
    });

    it('reaches a message of a closed conversation of the same contact', function () {
        $contact = Contact::factory()->create(['phone' => '+5511999990000']);
        $closed = Conversation::factory()->for($contact)->closed()->create();
        $quoted = Message::factory()->for($closed)->outbound(User::factory()->create())->withWamid('wamid.OLD')->create();

        $result = app(ReceiveWhatsappMessage::class)->handle(inbound(['context' => ['id' => 'wamid.OLD']]));

        expect($result->message?->reply_to_message_id)->toBe($quoted->id);
    });

    it('records the message with no reference for an unknown wamid', function () {
        $result = app(ReceiveWhatsappMessage::class)->handle(inbound(['context' => ['id' => 'wamid.UNKNOWN']]));

        expect($result->status)->toBe(InboundStatus::Recorded)
            ->and($result->message?->reply_to_message_id)->toBeNull();
    });

    it('ignores a wamid that belongs to another contact', function () {
        $other = Conversation::factory()->for(Contact::factory()->create(['phone' => '+5511999991111']))->for($this->atendimento)->create();
        Message::factory()->for($other)->outbound(User::factory()->create())->withWamid('wamid.OTHER')->create();

        $result = app(ReceiveWhatsappMessage::class)->handle(inbound(['context' => ['id' => 'wamid.OTHER']]));

        expect($result->status)->toBe(InboundStatus::Recorded)
            ->and($result->message?->reply_to_message_id)->toBeNull();
    });

    it('points a template button tap to the template message', function () {
        $contact = Contact::factory()->create(['phone' => '+5511999990000']);
        $conversation = Conversation::factory()->for($contact)->for($this->atendimento)->create();
        $template = Message::factory()->for($conversation)->outbound(User::factory()->create())->withWamid('wamid.TEMPLATE')->create();

        $result = app(ReceiveWhatsappMessage::class)->handle(inbound(['type' => 'button', 'button' => ['text' => 'Agora', 'payload' => 'Agora'], 'text' => null, 'context' => ['id' => 'wamid.TEMPLATE']]));

        expect($result->message?->reply_to_message_id)->toBe($template->id);
    });
});

describe('after a re-engagement template moved the conversation to another number', function () {
    beforeEach(function () {
        fakeWhatsapp();
        $this->main = WhatsappNumber::factory()->default()->create(['label' => 'Principal', 'phone' => '+5511999990100', 'phone_number_id' => '100000000000001']);
        $this->campaigns = WhatsappNumber::factory()->create(['label' => 'Campanhas', 'phone' => '+5511999990200', 'phone_number_id' => '100000000000002']);
        $this->conversation = Conversation::factory()->for(Contact::factory()->create(['phone' => '+5511999990000']))->for($this->atendimento)
            ->assignedTo($user = User::factory()->create())
            ->create(['whatsapp_number_id' => $this->main->id, 'last_inbound_at' => now()->subDays(2)]);

        app(SendTemplateMessage::class)
            ->handle($this->conversation, $user, WhatsappTemplate::factory()->for($this->campaigns, 'number')->create());
    });

    it('opens the window without a switch event when the client answers by that number', function () {
        app(ReceiveWhatsappMessage::class)->handle(inbound(), '100000000000002');

        $this->conversation->refresh();

        expect($this->conversation->whatsapp_number_id)->toBe($this->campaigns->id)
            ->and($this->conversation->whatsappWindowOpen())->toBeTrue()
            ->and(Message::query()->where('type', 'event')->where('body', 'like', 'Cliente passou a escrever%')->count())->toBe(0);
    });

    it('takes the conversation back to the previous number, with the existing event, when the client writes there', function () {
        app(ReceiveWhatsappMessage::class)->handle(inbound(), '100000000000001');

        $this->conversation->refresh();

        expect($this->conversation->whatsapp_number_id)->toBe($this->main->id)
            ->and($this->conversation->whatsappWindowOpen())->toBeTrue()
            ->and(Message::query()->where('type', 'event')->pluck('body')->all())
            ->toContain('Cliente passou a escrever pelo número Principal (+55 (11) 99999-0100)');
    });
});

const PHONE_ALERT_TEXT = 'Este número está registrado como %s de %s (%s). Pergunte ao cliente se ele realmente usa os dois números. Se for a mesma pessoa, avise a gerência para unir os contatos.';

it('writes a phone alert note when a new contact writes from a number registered on another contact', function () {
    $owner = Contact::factory()->create(['name' => 'Bruno Teste', 'phone' => '+5567991110000']);
    ContactPhone::factory()->create(['contact_id' => $owner->id, 'phone' => '+5511999990000', 'kind' => ContactPhoneKind::Previous]);

    $result = app(ReceiveWhatsappMessage::class)->handle(inbound());

    $note = $result->conversation->messages()->where('type', MessageType::Note->value)->sole();
    expect($note->body)->toBe(sprintf(PHONE_ALERT_TEXT, 'número antigo', 'Bruno Teste', '+55 (67) 99111-0000'))
        ->and($note->meta)->toBe(['note' => 'phone_alert'])
        ->and($note->user_id)->toBeNull()
        ->and($note->sender_name)->toBe(config('app.name'))
        ->and($note->isPhoneAlertNote())->toBeTrue()
        ->and($note->isAlertNote())->toBeTrue()
        ->and($note->noteLook())->toBe('phone_alert')
        ->and($note->id)->toBeGreaterThan($result->message->id);
});

it('writes the note for an existing contact whose conversation was closed, with the other kind label', function () {
    $owner = Contact::factory()->create(['name' => 'Bruno Teste', 'phone' => '+5567991110000']);
    ContactPhone::factory()->create(['contact_id' => $owner->id, 'phone' => '+5511999990000', 'kind' => ContactPhoneKind::Other]);
    $contact = Contact::factory()->create(['phone' => '+5511999990000']);
    Conversation::factory()->closed()->create(['contact_id' => $contact->id]);

    $result = app(ReceiveWhatsappMessage::class)->handle(inbound());

    expect($result->openedConversation)->toBeTrue()
        ->and($result->conversation->messages()->where('type', MessageType::Note->value)->sole()->body)
        ->toBe(sprintf(PHONE_ALERT_TEXT, 'outro número', 'Bruno Teste', '+55 (67) 99111-0000'));
});

it('writes no phone alert for an ordinary number', function () {
    $result = app(ReceiveWhatsappMessage::class)->handle(inbound());

    expect($result->conversation->messages()->where('type', MessageType::Note->value)->exists())->toBeFalse();
});

it('does not repeat the phone alert on the second message of the conversation', function () {
    $owner = Contact::factory()->create(['phone' => '+5567991110000']);
    ContactPhone::factory()->create(['contact_id' => $owner->id, 'phone' => '+5511999990000']);

    app(ReceiveWhatsappMessage::class)->handle(inbound());
    $second = app(ReceiveWhatsappMessage::class)->handle(inbound());

    expect($second->openedConversation)->toBeFalse()
        ->and(Message::where('type', MessageType::Note->value)->count())->toBe(1);
});

it('writes no phone alert when the registration belongs to a trashed contact', function () {
    $owner = Contact::factory()->create(['phone' => '+5567991110000']);
    ContactPhone::factory()->create(['contact_id' => $owner->id, 'phone' => '+5511999990000']);
    $owner->delete();

    $result = app(ReceiveWhatsappMessage::class)->handle(inbound());

    expect($result->conversation->messages()->where('type', MessageType::Note->value)->exists())->toBeFalse();
});

it('keeps the waiting mark of the client message when the phone alert is written', function () {
    $owner = Contact::factory()->create(['phone' => '+5567991110000']);
    ContactPhone::factory()->create(['contact_id' => $owner->id, 'phone' => '+5511999990000']);

    $result = app(ReceiveWhatsappMessage::class)->handle(inbound());
    $conversation = $result->conversation->refresh();

    expect($conversation->awaiting_reply_since?->equalTo($result->message->created_at))->toBeTrue()
        ->and($conversation->last_message_at?->equalTo($result->message->created_at))->toBeTrue();
});
