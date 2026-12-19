<?php

use App\Actions\Atendimento\ReceiveWhatsappMessage;
use App\Actions\Contacts\ContactActionNotAllowed;
use App\Actions\Contacts\MergeContacts;
use App\Enums\ContactEmailAlert;
use App\Enums\ContactEmailSource;
use App\Enums\ContactPersonType;
use App\Enums\ContactPhoneKind;
use App\Enums\MarketingConsent;
use App\Enums\MessageType;
use App\Events\ConversationChanged;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Models\ContactMerge;
use App\Models\ContactPhone;
use App\Models\Conversation;
use App\Models\Message;
use App\Support\EmailAlertCounter;
use App\Support\InboundWhatsappMessage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

beforeEach(fn () => Queue::fake());

function mergeContacts(Contact $a, Contact $b, string $primary, ContactPhoneKind $kind = ContactPhoneKind::Previous): Contact
{
    return app(MergeContacts::class)->handle($a, $b, $primary, $kind, auth()->user() ?? loginAsManager());
}

/**
 * An inbound message of the contact, `$minutesAgo` minutes ago.
 */
function inboundAgo(Conversation $conversation, int $minutesAgo): Message
{
    $message = Message::factory()->create(['conversation_id' => $conversation->id, 'type' => MessageType::Inbound]);
    $message->forceFill(['created_at' => now()->subMinutes($minutesAgo)])->save();

    return $message;
}

it('une no caso do cliente que trocou de número', function () {
    $actor = loginAsManager();
    $old = Contact::factory()->create(['name' => 'Emília Exemplo', 'phone' => '+5511988880000', 'email' => 'emilia@exemplo.test']);
    $new = Contact::factory()->create(['name' => 'Emília', 'phone' => '+5567991110000', 'wa_id' => '556791110000']);
    Conversation::factory()->closed()->count(2)->create(['contact_id' => $old->id]);
    Conversation::factory()->legacy()->create(['contact_id' => $old->id]);
    $open = Conversation::factory()->create(['contact_id' => $new->id, 'last_inbound_at' => now()->subMinutes(10)]);
    inboundAgo($open, 10);
    ContactEmail::factory()->create([
        'contact_id' => $new->id, 'email' => 'emilia@exemplo.test', 'alert' => ContactEmailAlert::OtherContact,
        'alert_conversation_id' => $open->id, 'source' => ContactEmailSource::Conversation,
    ]);
    expect(EmailAlertCounter::count())->toBe(1);

    $kept = app(MergeContacts::class)->handle($old, $new, '+5567991110000', ContactPhoneKind::Previous, $actor);

    expect($kept->id)->toBe($old->id)
        ->and($kept->phone)->toBe('+5567991110000')
        ->and($kept->wa_id)->toBe('556791110000')
        ->and($kept->uf)->toBe('MS')
        ->and($kept->name)->toBe('Emília Exemplo')
        ->and($kept->phones()->pluck('kind', 'phone')->all())->toBe(['+5511988880000' => ContactPhoneKind::Previous])
        ->and(Conversation::withLegacy()->where('contact_id', $old->id)->count())->toBe(4)
        ->and(Contact::withTrashed()->find($new->id))->toBeNull()
        ->and($kept->emails()->where('email', 'emilia@exemplo.test')->count())->toBe(1)
        ->and(EmailAlertCounter::count())->toBe(0)
        ->and(ContactMerge::where('contact_id', $old->id)->value('primary_phone'))->toBe('+5567991110000')
        ->and($open->refresh()->last_inbound_at)->not->toBeNull()
        ->and($kept->inbound_cutoff_at)->toBeNull();
});

it('keeps the contact of the smaller id, whatever the order of the arguments', function (bool $smallerFirst, string $primary) {
    $actor = loginAsManager();
    $smaller = Contact::factory()->create(['name' => 'Emília Exemplo', 'phone' => '+5511988880000']);
    $larger = Contact::factory()->create(['name' => 'Emília', 'phone' => '+5567991110000']);
    $moved = Conversation::factory()->closed()->create(['contact_id' => $larger->id]);
    [$a, $b] = $smallerFirst ? [$smaller, $larger] : [$larger, $smaller];

    $kept = mergeContacts($a, $b, $primary);

    $other = $primary === '+5511988880000' ? '+5567991110000' : '+5511988880000';
    $merge = ContactMerge::query()->sole();

    expect($smaller->id)->toBeLessThan($larger->id)
        ->and($kept->id)->toBe($smaller->id)
        ->and($kept->name)->toBe('Emília Exemplo')
        ->and($kept->phone)->toBe($primary)
        ->and($kept->phones()->pluck('kind', 'phone')->all())->toBe([$other => ContactPhoneKind::Previous])
        ->and(Contact::withTrashed()->find($larger->id))->toBeNull()
        ->and(Contact::withTrashed()->count())->toBe(1)
        ->and($moved->refresh()->contact_id)->toBe($smaller->id)
        ->and($merge->contact_id)->toBe($smaller->id)
        ->and($merge->primary_phone)->toBe($primary)
        ->and($merge->user_id)->toBe($actor->id)
        ->and($merge->absorbed['id'])->toBe($larger->id)
        ->and($merge->absorbed['phone'])->toBe('+5567991110000')
        ->and($merge->absorbed['conversation_ids'])->toBe([$moved->id]);
})->with([
    'smaller first, its phone stays' => [true, '+5511988880000'],
    'smaller first, the other phone stays' => [true, '+5567991110000'],
    'larger first, its phone stays' => [false, '+5567991110000'],
    'larger first, the other phone stays' => [false, '+5511988880000'],
]);

it('records the merge on the open conversation of the kept contact', function () {
    $actor = loginAsManager();
    $actor->forceFill(['name' => 'Gerente Exemplo'])->save();
    $smaller = Contact::factory()->create(['phone' => '+5511988880000']);
    $larger = Contact::factory()->create(['phone' => '+5567991110000']);
    $open = Conversation::factory()->create(['contact_id' => $smaller->id, 'last_inbound_at' => now()->subMinutes(10)]);

    mergeContacts($larger, $smaller, '+5511988880000');

    expect($open->refresh()->last_inbound_at)->not->toBeNull()
        ->and($open->messages()->where('type', MessageType::Event)->pluck('body')->all())
        ->toBe(['Gerente Exemplo uniu este contato ao cadastro de +55 (67) 99111-0000']);
});

it('closes the window of the open conversation of the number that did not stay primary', function () {
    $actor = loginAsManager();
    $actor->forceFill(['name' => 'Gerente Exemplo'])->save();
    $older = Contact::factory()->create(['phone' => '+5511988880000', 'wa_id' => '5511988880000']);
    $newer = Contact::factory()->create(['phone' => '+5567991110000', 'wa_id' => '556791110000']);
    $open = Conversation::factory()->create(['contact_id' => $newer->id, 'last_inbound_at' => now()->subMinutes(10)]);
    inboundAgo($open, 10);

    $kept = mergeContacts($newer, $older, '+5511988880000', ContactPhoneKind::Other);

    expect($kept->id)->toBe($older->id)
        ->and($kept->phone)->toBe('+5511988880000')
        ->and($kept->wa_id)->toBe('5511988880000')
        ->and($kept->phones()->pluck('kind', 'phone')->all())->toBe(['+5567991110000' => ContactPhoneKind::Other])
        ->and($kept->inbound_cutoff_at)->not->toBeNull()
        ->and($open->refresh()->contact_id)->toBe($older->id)
        ->and($open->last_inbound_at)->toBeNull()
        ->and($open->messages()->where('type', MessageType::Event)->orderBy('id')->pluck('body')->all())->toBe([
            'Telefone do contato trocado para +55 (11) 98888-0000. A janela de 24 h recomeça quando o cliente escrever pelo número novo.',
            'Gerente Exemplo uniu este contato ao cadastro de +55 (11) 98888-0000',
        ]);
});

it('keeps the window when the open conversation was already on the primary number', function () {
    $actor = loginAsManager();
    $actor->forceFill(['name' => 'Gerente Exemplo'])->save();
    $older = Contact::factory()->create(['phone' => '+5511988880000']);
    $newer = Contact::factory()->create(['phone' => '+5567991110000']);
    $closed = Conversation::factory()->closed()->create(['contact_id' => $older->id]);
    inboundAgo($closed, 60 * 30);
    $open = Conversation::factory()->create(['contact_id' => $newer->id, 'last_inbound_at' => now()->subMinutes(10)]);

    $kept = mergeContacts($older, $newer, '+5567991110000');

    expect($open->refresh()->last_inbound_at)->not->toBeNull()
        ->and($kept->inbound_cutoff_at)->toBeNull()
        ->and($open->messages()->where('type', MessageType::Event)->pluck('body')->all())
        ->toBe(['Gerente Exemplo uniu este contato ao cadastro de +55 (11) 98888-0000'])
        ->and($closed->messages()->where('type', MessageType::Event)->exists())->toBeFalse();
});

it('cuts the window when the side that did not stay primary got a message in the last 24 h', function () {
    $older = Contact::factory()->create(['phone' => '+5511988880000']);
    $newer = Contact::factory()->create(['phone' => '+5567991110000']);
    $closed = Conversation::factory()->closed()->create(['contact_id' => $older->id]);
    inboundAgo($closed, 60 * 3);
    Conversation::factory()->create(['contact_id' => $newer->id, 'last_inbound_at' => now()->subMinutes(10)]);

    $kept = mergeContacts($older, $newer, '+5567991110000');

    expect($kept->inbound_cutoff_at)->not->toBeNull();
});

it('keeps one row per repeated email, the active one winning over the removed one', function () {
    $older = Contact::factory()->create(['phone' => '+5511988880000', 'email' => 'principal@exemplo.test']);
    $newer = Contact::factory()->create(['phone' => '+5567991110000', 'email' => 'outro@exemplo.test']);
    $removedHere = ContactEmail::factory()->removed()->create(['contact_id' => $older->id, 'email' => 'repetido@exemplo.test']);
    $activeThere = ContactEmail::factory()->create(['contact_id' => $newer->id, 'email' => 'repetido@exemplo.test', 'source' => ContactEmailSource::Conversation]);
    ContactEmail::factory()->create(['contact_id' => $older->id, 'email' => 'empate@exemplo.test', 'source' => ContactEmailSource::Manual]);
    ContactEmail::factory()->create(['contact_id' => $newer->id, 'email' => 'empate@exemplo.test', 'source' => ContactEmailSource::Conversation]);

    $kept = mergeContacts($older, $newer, '+5511988880000');

    $repeated = $kept->emails()->where('email', 'repetido@exemplo.test')->sole();
    expect($repeated->id)->toBe($activeThere->id)
        ->and($repeated->removed_at)->toBeNull()
        ->and(ContactEmail::find($removedHere->id))->toBeNull()
        ->and($kept->emails()->where('email', 'empate@exemplo.test')->sole()->source)->toBe(ContactEmailSource::Manual)
        ->and($kept->emails()->where('email', 'outro@exemplo.test')->sole()->removed_at)->toBeNull()
        ->and($kept->email)->toBe('principal@exemplo.test')
        ->and($kept->emails()->count())->toBe(4);
});

it('marks as reviewed the other_contact alert between the two contacts', function () {
    $actor = loginAsManager();
    $older = Contact::factory()->create(['phone' => '+5511988880000']);
    $newer = Contact::factory()->create(['phone' => '+5567991110000']);
    $open = Conversation::factory()->create(['contact_id' => $newer->id]);
    ContactEmail::factory()->removed()->create(['contact_id' => $older->id, 'email' => 'emilia@exemplo.test']);
    $alert = ContactEmail::factory()->create([
        'contact_id' => $newer->id, 'email' => 'emilia@exemplo.test', 'alert' => ContactEmailAlert::OtherContact,
        'alert_conversation_id' => $open->id,
    ]);
    $elsewhere = ContactEmail::factory()->create([
        'contact_id' => $newer->id, 'email' => 'terceiro@exemplo.test', 'alert' => ContactEmailAlert::OtherContact,
        'alert_conversation_id' => $open->id,
    ]);
    ContactEmail::factory()->create(['contact_id' => Contact::factory()->create()->id, 'email' => 'terceiro@exemplo.test']);

    $kept = mergeContacts($older, $newer, '+5511988880000');

    expect($alert->refresh()->contact_id)->toBe($kept->id)
        ->and($alert->reviewed_at)->not->toBeNull()
        ->and($alert->reviewed_by_user_id)->toBe($actor->id)
        ->and($kept->email)->toBe('emilia@exemplo.test')
        ->and($elsewhere->refresh()->reviewed_at)->toBeNull()
        ->and(EmailAlertCounter::count())->toBe(1);
});

it('takes the primary email of the absorbed contact when the kept one has none', function () {
    $older = Contact::factory()->create(['phone' => '+5511988880000']);
    $newer = Contact::factory()->create(['phone' => '+5567991110000', 'email' => 'emilia@exemplo.test']);

    $kept = mergeContacts($older, $newer, '+5511988880000');

    expect($kept->email)->toBe('emilia@exemplo.test')
        ->and($kept->emails()->sole()->email)->toBe('emilia@exemplo.test');
});

it('fills only the empty profile fields with the absorbed contact', function () {
    $older = Contact::factory()->create([
        'name' => 'Emília Exemplo', 'phone' => '+5511988880000', 'city' => null,
        'person_type' => ContactPersonType::Company, 'birthday' => null,
    ]);
    $newer = Contact::factory()->create([
        'name' => 'Outra Emília', 'phone' => '+5567991110000', 'city' => 'Campo Grande',
        'person_type' => ContactPersonType::Person, 'birthday' => '1990-05-04',
    ]);

    $kept = mergeContacts($older, $newer, '+5511988880000');

    expect($kept->name)->toBe('Emília Exemplo')
        ->and($kept->city)->toBe('Campo Grande')
        ->and($kept->person_type)->toBe(ContactPersonType::Company)
        ->and($kept->birthday?->toDateString())->toBe('1990-05-04')
        ->and($kept->uf)->toBe('SP');
});

it('takes the absorbed name when the kept one is just the phone', function () {
    $older = Contact::factory()->create(['name' => '+55 (11) 98888-0000', 'phone' => '+5511988880000']);
    $newer = Contact::factory()->create(['name' => 'Emília Exemplo', 'phone' => '+5567991110000']);

    expect(mergeContacts($older, $newer, '+5567991110000')->name)->toBe('Emília Exemplo');
});

it('keeps a UF chosen by the team', function () {
    $older = Contact::factory()->create(['phone' => '+5511988880000', 'uf' => 'RJ', 'uf_is_manual' => true]);
    $newer = Contact::factory()->create(['phone' => '+5567991110000']);

    expect(mergeContacts($older, $newer, '+5567991110000')->uf)->toBe('RJ');
});

it('keeps the refusal of offers of either contact', function () {
    $older = Contact::factory()->create(['phone' => '+5511988880000', 'marketing_consent' => MarketingConsent::Granted, 'marketing_consent_at' => now()->subYear()]);
    $newer = Contact::factory()->create(['phone' => '+5567991110000', 'marketing_consent' => MarketingConsent::Refused, 'marketing_consent_at' => now()->subDay()]);

    $kept = mergeContacts($older, $newer, '+5511988880000');

    expect($kept->marketing_consent)->toBe(MarketingConsent::Refused)
        ->and($kept->marketing_consent_at?->toDateString())->toBe(now()->subDay()->toDateString());
});

it('sums the JetSales rows and keeps the jetsales id of the kept contact or else the absorbed one', function () {
    $older = Contact::factory()->create(['phone' => '+5511988880000', 'jetsales_data' => [['number' => '5511988880000']]]);
    $newer = Contact::factory()->create(['phone' => '+5567991110000', 'jetsales_id' => 4321, 'jetsales_data' => [['number' => '556791110000']]]);

    $kept = mergeContacts($older, $newer, '+5511988880000');

    expect($kept->jetsales_data)->toBe([['number' => '5511988880000'], ['number' => '556791110000']])
        ->and($kept->jetsales_id)->toBe(4321);
});

it('moves the number that stops being primary out of a third contact and records it', function () {
    $older = Contact::factory()->create(['name' => 'Emília Exemplo', 'phone' => '+5511988880000', 'email' => 'emilia@exemplo.test', 'jetsales_id' => 55]);
    $newer = Contact::factory()->create(['name' => 'Emília', 'phone' => '+5567991110000', 'email' => 'emi@exemplo.test']);
    $third = Contact::factory()->create();
    ContactPhone::factory()->create(['contact_id' => $third->id, 'phone' => '+5567991110000', 'kind' => ContactPhoneKind::Other]);
    $moved = Conversation::factory()->closed()->create(['contact_id' => $newer->id]);
    $actor = loginAsManager();

    $kept = mergeContacts($older, $newer, '+5511988880000');

    $row = ContactPhone::where('phone', '+5567991110000')->sole();
    $log = ContactMerge::where('contact_id', $kept->id)->sole();
    expect($row->contact_id)->toBe($kept->id)
        ->and($row->kind)->toBe(ContactPhoneKind::Previous)
        ->and($row->created_by_user_id)->toBe($actor->id)
        ->and($log->user_id)->toBe($actor->id)
        ->and($log->primary_phone)->toBe('+5511988880000')
        ->and($log->absorbed)->toMatchArray([
            'id' => $newer->id,
            'name' => 'Emília',
            'phone' => '+5567991110000',
            'source' => 'manual',
            'jetsales_id' => null,
            'emails' => [['email' => 'emi@exemplo.test', 'source' => 'manual', 'removed' => false]],
            'created_at' => $newer->created_at?->toIso8601String(),
            'conversation_ids' => [$moved->id],
            'moved_phone_from_contact_id' => $third->id,
        ]);
});

it('brings the other numbers and the earlier merges of the absorbed contact', function () {
    $older = Contact::factory()->create(['phone' => '+5511988880000']);
    $newer = Contact::factory()->create(['phone' => '+5567991110000']);
    $extra = ContactPhone::factory()->create(['contact_id' => $newer->id, 'kind' => ContactPhoneKind::Other]);
    ContactPhone::factory()->create(['contact_id' => $older->id, 'phone' => '+5567991110000']);
    $earlier = ContactMerge::create(['contact_id' => $newer->id, 'absorbed' => ['id' => 1], 'primary_phone' => '+5567991110000', 'user_id' => null]);

    $kept = mergeContacts($older, $newer, '+5567991110000');

    expect($extra->refresh()->contact_id)->toBe($kept->id)
        ->and($kept->phones()->pluck('phone')->all())->toEqualCanonicalizing([$extra->phone, '+5511988880000'])
        ->and($earlier->refresh()->contact_id)->toBe($kept->id);
});

it('tells the screens about every moved conversation', function () {
    $older = Contact::factory()->create(['phone' => '+5511988880000']);
    $newer = Contact::factory()->create(['phone' => '+5567991110000']);
    $moved = Conversation::factory()->closed()->count(2)->create(['contact_id' => $newer->id]);
    $legacy = Conversation::factory()->legacy()->create(['contact_id' => $newer->id]);
    Event::fake([ConversationChanged::class]);

    mergeContacts($older, $newer, '+5511988880000');

    foreach ([...$moved->pluck('id'), $legacy->id] as $id) {
        Event::assertDispatched(ConversationChanged::class, fn (ConversationChanged $event) => $event->conversationId === $id);
    }
});

it('accepts the primary phone typed with a mask', function () {
    $older = Contact::factory()->create(['phone' => '+5511988880000']);
    $newer = Contact::factory()->create(['phone' => '+5567991110000']);

    expect(mergeContacts($older, $newer, '(67) 99111-0000')->phone)->toBe('+5567991110000');
});

it('refuses two contacts with open conversations', function () {
    $a = Contact::factory()->create(['phone' => '+5511988880000']);
    $b = Contact::factory()->create(['phone' => '+5567991110000']);
    Conversation::factory()->create(['contact_id' => $a->id]);
    Conversation::factory()->create(['contact_id' => $b->id]);

    expect(fn () => mergeContacts($a, $b, '+5511988880000'))
        ->toThrow(ContactActionNotAllowed::class, 'Os dois contatos têm conversa aberta. Feche uma delas antes de unir.');
});

it('refuses the same contact', function () {
    $a = Contact::factory()->create(['phone' => '+5511988880000']);

    expect(fn () => mergeContacts($a, $a, '+5511988880000'))
        ->toThrow(ContactActionNotAllowed::class, 'Escolha dois contatos diferentes.');
});

it('refuses trashed and simulation contacts', function () {
    $a = Contact::factory()->create(['phone' => '+5511988880000']);
    $trashed = Contact::factory()->create(['phone' => '+5567991110000']);
    $trashed->delete();
    $simulation = Contact::factory()->simulation()->create();

    expect(fn () => mergeContacts($a, $trashed, '+5511988880000'))
        ->toThrow(ContactActionNotAllowed::class, 'Contato na lixeira: restaure antes de editar.')
        ->and(fn () => mergeContacts($simulation, $a, '+5511988880000'))
        ->toThrow(ContactActionNotAllowed::class, 'Contato de simulação não tem cadastro.');
    expect(Contact::withTrashed()->find($trashed->id))->not->toBeNull();
});

it('refuses a primary phone that belongs to neither contact', function (string $primary) {
    $a = Contact::factory()->create(['phone' => '+5511988880000']);
    $b = Contact::factory()->create(['phone' => '+5567991110000']);
    $other = ContactPhone::factory()->create(['contact_id' => $a->id]);

    expect(fn () => mergeContacts($a, $b, $primary === 'other' ? $other->phone : $primary))
        ->toThrow(ContactActionNotAllowed::class, 'Escolha como principal o número de um dos dois contatos.');
    expect(Contact::find($b->id))->not->toBeNull();
})->with(['other number of one of them' => 'other', 'invalid' => '123']);

it('needs the merge permission', function () {
    $actor = loginAsAttendant();
    $a = Contact::factory()->create(['phone' => '+5511988880000']);
    $b = Contact::factory()->create(['phone' => '+5567991110000']);

    expect(fn () => app(MergeContacts::class)->handle($a, $b, '+5511988880000', ContactPhoneKind::Previous, $actor))
        ->toThrow(AuthorizationException::class);
    expect(Contact::find($b->id))->not->toBeNull();
});

it('lands the next message of the primary number on the merged contact', function () {
    $older = Contact::factory()->create(['phone' => '+5511988880000']);
    $newer = Contact::factory()->create(['phone' => '+5567991110000']);
    $open = Conversation::factory()->create(['contact_id' => $newer->id]);
    mergeContacts($older, $newer, '+5567991110000');

    $inbound = InboundWhatsappMessage::fromMeta(
        ['from' => '5567991110000', 'id' => 'wamid.uniao-1', 'type' => 'text', 'text' => ['body' => 'Oi']],
        [['wa_id' => '5567991110000', 'profile' => ['name' => 'Emília']]],
    );
    $result = app(ReceiveWhatsappMessage::class)->handle($inbound);

    expect($result->conversation?->id)->toBe($open->id)
        ->and($result->conversation?->contact_id)->toBe($older->id)
        ->and(Contact::withTrashed()->count())->toBe(1);
});

it('takes the advisory locks of both phones in alphabetical order before locking rows', function () {
    $a = Contact::factory()->create(['phone' => '+5567991110000']);
    $b = Contact::factory()->create(['phone' => '+5511988880000']);
    $actor = loginAsManager();
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = [$query->sql, $query->bindings];
    });

    mergeContacts($a, $b, '+5511988880000');

    $advisory = array_keys(array_filter($queries, fn (array $q) => str_contains($q[0], 'pg_advisory_xact_lock(hashtext(?))')));
    $firstRowLock = array_key_first(array_filter($queries, fn (array $q) => str_contains($q[0], 'for update')));

    expect(array_map(fn (int $i) => $queries[$i][1], $advisory))->toBe([['+5511988880000'], ['+5567991110000']])
        ->and($firstRowLock)->toBeGreaterThan(max($advisory));
});
