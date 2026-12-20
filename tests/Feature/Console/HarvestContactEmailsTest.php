<?php

use App\Enums\MessageType;
use App\Models\ClosingReason;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use Illuminate\Console\Scheduling\Schedule;

function harvestConversation(string $text, array $state = [], ?Contact $contact = null): Conversation
{
    $contact ??= Contact::factory()->create(['email' => null]);
    $factory = Conversation::factory()->for(Stage::factory()->create())->state(['contact_id' => $contact->id] + $state);

    $conversation = $factory->create();
    Message::factory()->create(['conversation_id' => $conversation->id, 'body' => $text]);

    return $conversation;
}

it('harvests every conversation, closed included, without notes', function () {
    harvestConversation('ana@exemplo.com');
    harvestConversation('bia@gmial.com', ['closed_at' => now(), 'closing_reason_id' => ClosingReason::factory()->create()->id]);

    $this->artisan('contacts:harvest-emails')
        ->expectsOutput('Conversas lidas: 2')
        ->expectsOutput('E-mails gravados: 2')
        ->expectsOutput('Contatos que ganharam o primeiro e-mail: 1')
        ->expectsOutput('Com cara de erro de digitação: 1')
        ->expectsOutput('Já em outro contato: 0')
        ->assertSuccessful();

    expect(ContactEmail::count())->toBe(2)
        ->and(Message::where('type', MessageType::Note->value)->count())->toBe(0);
});

it('skips simulation and trashed contacts', function () {
    harvestConversation('ana@exemplo.com', contact: Contact::factory()->create(['is_simulation' => true, 'email' => null]));
    harvestConversation('bia@exemplo.com', contact: tap(Contact::factory()->create(['email' => null]))->delete());

    $this->artisan('contacts:harvest-emails')
        ->expectsOutput('Conversas lidas: 0')
        ->expectsOutput('E-mails gravados: 0')
        ->expectsOutput('Contatos que ganharam o primeiro e-mail: 0')
        ->expectsOutput('Com cara de erro de digitação: 0')
        ->expectsOutput('Já em outro contato: 0')
        ->assertSuccessful();

    expect(ContactEmail::count())->toBe(0);
});

it('writes nothing on a dry run', function () {
    harvestConversation('ana@exemplo.com');
    harvestConversation('bia@gmial.com');

    $this->artisan('contacts:harvest-emails --dry-run --open')
        ->expectsOutput('Conversas lidas: 2')
        ->expectsOutput('E-mails gravados: 2')
        ->expectsOutput('Simulação: nada foi gravado.')
        ->assertSuccessful();

    expect(ContactEmail::count())->toBe(0)
        ->and(Message::where('type', MessageType::Note->value)->count())->toBe(0)
        ->and(Contact::whereNotNull('email')->count())->toBe(0);
});

it('with --open reads only open conversations and writes the alert note', function () {
    harvestConversation('ana@gmial.com');
    harvestConversation('bia@exemplo.com', ['closed_at' => now(), 'closing_reason_id' => ClosingReason::factory()->create()->id]);

    $this->artisan('contacts:harvest-emails --open')->expectsOutput('Conversas lidas: 1')->assertSuccessful();

    expect(ContactEmail::count())->toBe(1)
        ->and(Message::where('type', MessageType::Note->value)->count())->toBe(1);
});

it('adds nothing on a second run', function () {
    harvestConversation('ana@exemplo.com');

    $this->artisan('contacts:harvest-emails')->assertSuccessful();
    $this->artisan('contacts:harvest-emails')->expectsOutput('E-mails gravados: 0')->assertSuccessful();
});

it('is scheduled for 3am of each company, looked for every 15 minutes', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'contacts:harvest-emails --open'));

    expect($event)->not->toBeNull()
        ->and((string) $event->command)->toContain('tenants:each', '--local-time=03:00')
        ->and($event->expression)->toBe('*/15 * * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('counts a dry run like a real run when the same email shows up in several conversations', function () {
    $contact = Contact::factory()->create(['email' => null]);
    harvestConversation('ana@exemplo.com', contact: $contact);
    harvestConversation('de novo: ana@exemplo.com', contact: $contact);
    harvestConversation('bia@gmial.com', contact: $contact);
    harvestConversation('bia@gmial.com', contact: $contact);

    $this->artisan('contacts:harvest-emails --dry-run')
        ->expectsOutput('Conversas lidas: 4')
        ->expectsOutput('E-mails gravados: 2')
        ->expectsOutput('Contatos que ganharam o primeiro e-mail: 1')
        ->expectsOutput('Com cara de erro de digitação: 1')
        ->assertSuccessful();

    $this->artisan('contacts:harvest-emails')
        ->expectsOutput('E-mails gravados: 2')
        ->expectsOutput('Contatos que ganharam o primeiro e-mail: 1')
        ->expectsOutput('Com cara de erro de digitação: 1')
        ->assertSuccessful();
});
