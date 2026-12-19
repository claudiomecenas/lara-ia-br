<?php

use App\Actions\Legacy\ImportJetSalesLegacy;
use App\Enums\ContactSource;
use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Events\ConversationChanged;
use App\Events\StagesChanged;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Tests\Support\JetSalesBackup;

beforeEach(function () {
    foreach (['SDR', 'ATENDIMENTO', 'FOLLOW UP', 'LOGISTICA', 'Legado Analisar'] as $position => $name) {
        $this->stages[$name] = Stage::factory()->create(['name' => $name, 'position' => $position]);
    }

    $this->ingrid = User::factory()->create(['name' => 'Ingrid da Seu Transfer', 'email' => 'ingrid@seutransfer.com.br']);
    $this->aliah = User::factory()->create(['name' => 'Aliah da Seu Transfer', 'email' => 'aliah@seutransfer.com.br']);
    $this->felipe = User::factory()->create(['name' => 'Felipe COO da Seu Transfer', 'email' => 'felipe@seutransfer.com.br']);
    $this->claudio = User::factory()->create(['name' => 'Claudio CEO da Seu Transfer', 'email' => 'mecenas@seutransfer.com.br']);

    $this->contact = Contact::factory()->create([
        'name' => 'Marina Exemplo',
        'jetsales_id' => 500001,
        'jetsales_data' => [['id' => '500001', 'name' => 'Marina Exemplo']],
    ]);

    $this->import = fn (array $tickets, array $messages = [], bool $dryRun = false, string $raw = '', ?array $contacts = null) => app(ImportJetSalesLegacy::class)
        ->handle(JetSalesBackup::write($tickets, $messages, $raw, $contacts), $dryRun);

    $this->legacy = fn (int $ticketId): Conversation => Conversation::legacyOnly()->where('jetsales_ticket_id', $ticketId)->firstOrFail();
});

it('imports a ticket as a legacy conversation of its contact', function () {
    $report = ($this->import)([JetSalesBackup::ticket()]);

    $conversation = ($this->legacy)(700001);

    expect($conversation->contact_id)->toBe($this->contact->id)
        ->and($conversation->is_legacy)->toBeTrue()
        ->and($conversation->is_simulation)->toBeFalse()
        ->and($conversation->stage_id)->toBe($this->stages['ATENDIMENTO']->id)
        ->and($conversation->assigned_user_id)->toBe($this->ingrid->id)
        ->and($conversation->jetsales_status)->toBe('closed')
        ->and($conversation->opened_at->toDateTimeString())->toBe('2024-03-05 14:30:00')
        ->and($conversation->created_at->toDateTimeString())->toBe('2024-03-05 14:30:00')
        ->and($conversation->closed_at->toDateTimeString())->toBe('2024-03-06 09:00:00')
        ->and($conversation->position)->toBe(0)
        ->and($conversation->unread_count)->toBe(0)
        ->and($conversation->summary)->toBeNull()
        ->and($conversation->closing_reason_id)->toBeNull()
        ->and($conversation->closed_by_user_id)->toBeNull()
        ->and($conversation->closed_by_ai)->toBeFalse()
        ->and($conversation->last_message_preview)->toBeNull()
        ->and($conversation->jetsales_data)->toMatchArray(['id' => '700001', 'contactId' => '500001', 'queueId' => '230', 'userId' => '342'])
        ->and($conversation->jetsales_data)->not->toHaveKey('lastMessage')
        ->and($report->ticketsRead)->toBe(1)
        ->and($report->ticketsCreated)->toBe(1)
        ->and($report->ticketsUpdated)->toBe(0)
        ->and($report->byStage)->toBe(['ATENDIMENTO' => 1])
        ->and($report->byAssignee)->toBe(['Ingrid da Seu Transfer' => 1])
        ->and($report->byStatus)->toBe(['closed' => 1]);
});

it('maps each JetSales department to its stage', function (string $queueId, string $stage) {
    ($this->import)([JetSalesBackup::ticket(['queueId' => $queueId])]);

    expect(($this->legacy)(700001)->stage_id)->toBe($this->stages[$stage]->id);
})->with([
    ['394', 'SDR'],
    ['230', 'ATENDIMENTO'],
    ['403', 'FOLLOW UP'],
    ['405', 'FOLLOW UP'],
    ['404', 'FOLLOW UP'],
    ['228', 'LOGISTICA'],
    ['999', 'LOGISTICA'],
    ['', 'Legado Analisar'],
]);

it('maps the ticket owner to the user', function (string $userId, ?string $email) {
    $report = ($this->import)([JetSalesBackup::ticket(['userId' => $userId])]);

    $expected = $email === null ? null : User::query()->where('email', $email)->firstOrFail();

    expect(($this->legacy)(700001)->assigned_user_id)->toBe($expected?->id)
        ->and($report->byAssignee)->toBe([$expected === null ? 'Sem responsável' : $expected->name => 1]);
})->with([
    ['342', 'ingrid@seutransfer.com.br'],
    ['874', 'aliah@seutransfer.com.br'],
    ['343', 'felipe@seutransfer.com.br'],
    ['344', 'felipe@seutransfer.com.br'],
    ['', null],
    ['12345', null],
]);

it('finds the contact by an id kept in jetsales_data and imports for a trashed contact', function () {
    $merged = Contact::factory()->create([
        'jetsales_id' => 500010,
        'jetsales_data' => [['id' => '500010'], ['id' => '500011']],
    ]);
    $trashed = Contact::factory()->create(['jetsales_id' => 500020, 'jetsales_data' => [['id' => '500020']]]);
    $trashed->delete();

    ($this->import)([
        JetSalesBackup::ticket(['id' => '700002', 'contactId' => '500011']),
        JetSalesBackup::ticket(['id' => '700003', 'contactId' => '500020']),
    ]);

    expect(($this->legacy)(700002)->contact_id)->toBe($merged->id)
        ->and(($this->legacy)(700003)->contact_id)->toBe($trashed->id);
});

it('skips a ticket whose contact is not in Lara Atende', function () {
    $report = ($this->import)([
        JetSalesBackup::ticket(['id' => '700002', 'contactId' => '599999']),
        JetSalesBackup::ticket(),
    ]);

    expect(Conversation::legacyOnly()->count())->toBe(1)
        ->and($report->ticketsRead)->toBe(2)
        ->and($report->ticketsCreated)->toBe(1)
        ->and($report->ticketsSkipped)->toBe(['contact_not_found' => 1]);
});

it('keeps a ticket still open in the JetSales as a closed archive with its status', function () {
    $report = ($this->import)([JetSalesBackup::ticket(['status' => 'open', 'closedAt' => '', 'updatedAt' => '2024-03-07T08:15:00.000Z'])]);

    $conversation = ($this->legacy)(700001);

    expect($conversation->jetsales_status)->toBe('open')
        ->and($conversation->isOpen())->toBeFalse()
        ->and($conversation->closed_at->toDateTimeString())->toBe('2024-03-07 08:15:00')
        ->and($report->byStatus)->toBe(['open' => 1]);
});

it('updates the same conversation on a second run', function () {
    ($this->import)([JetSalesBackup::ticket(['status' => 'open', 'closedAt' => '', 'queueId' => '394', 'userId' => ''])]);
    $first = ($this->legacy)(700001);

    $report = ($this->import)([JetSalesBackup::ticket(['status' => 'closed', 'closedAt' => '2024-03-09T12:00:00.000Z', 'queueId' => '228', 'userId' => '874'])]);
    $second = ($this->legacy)(700001);

    expect(Conversation::legacyOnly()->count())->toBe(1)
        ->and($second->id)->toBe($first->id)
        ->and($second->stage_id)->toBe($this->stages['LOGISTICA']->id)
        ->and($second->assigned_user_id)->toBe($this->aliah->id)
        ->and($second->jetsales_status)->toBe('closed')
        ->and($second->closed_at->toDateTimeString())->toBe('2024-03-09 12:00:00')
        ->and($second->jetsales_data['queueId'])->toBe('228')
        ->and($report->ticketsCreated)->toBe(0)
        ->and($report->ticketsUpdated)->toBe(1);
});

it('never touches a conversation that left the legacy', function () {
    $promoted = Conversation::factory()->for($this->contact)->for($this->stages['ATENDIMENTO'])->create([
        'jetsales_ticket_id' => 700001,
        'jetsales_status' => 'open',
        'assigned_user_id' => $this->felipe->id,
    ]);

    $report = ($this->import)([JetSalesBackup::ticket(['queueId' => '228', 'userId' => '874'])]);

    $fresh = Conversation::query()->findOrFail($promoted->id);

    expect($fresh->stage_id)->toBe($this->stages['ATENDIMENTO']->id)
        ->and($fresh->assigned_user_id)->toBe($this->felipe->id)
        ->and($fresh->isOpen())->toBeTrue()
        ->and($fresh->jetsales_status)->toBe('open')
        ->and(Conversation::legacyOnly()->count())->toBe(0)
        ->and($report->ticketsOnBoard)->toBe(1)
        ->and($report->ticketsCreated)->toBe(0)
        ->and($report->ticketsUpdated)->toBe(0);
});

it('writes nothing in a dry run and reports the same numbers', function () {
    $tickets = [
        JetSalesBackup::ticket(),
        JetSalesBackup::ticket(['id' => '700002', 'contactId' => '599999']),
    ];

    $dry = ($this->import)($tickets, dryRun: true);

    expect(Conversation::withLegacy()->count())->toBe(0);

    $real = ($this->import)($tickets);

    expect((array) $dry)->toBe((array) $real)
        ->and(Conversation::legacyOnly()->count())->toBe(1);
});

it('finds the stages whatever the letter case', function () {
    $this->stages['LOGISTICA']->update(['name' => 'Logistica']);
    $this->stages['Legado Analisar']->update(['name' => 'LEGADO ANALISAR']);

    ($this->import)([
        JetSalesBackup::ticket(['queueId' => '228']),
        JetSalesBackup::ticket(['id' => '700002', 'queueId' => '']),
    ]);

    expect(($this->legacy)(700001)->stage_id)->toBe($this->stages['LOGISTICA']->id)
        ->and(($this->legacy)(700002)->stage_id)->toBe($this->stages['Legado Analisar']->id);
});

it('stops before writing when a stage is missing', function () {
    $this->stages['Legado Analisar']->delete();

    expect(fn () => ($this->import)([JetSalesBackup::ticket()]))
        ->toThrow(InvalidArgumentException::class, 'Etapa não encontrada: Legado Analisar');

    expect(Conversation::withLegacy()->count())->toBe(0);
});

it('stops before writing when a user is missing', function () {
    $this->claudio->delete();

    expect(fn () => ($this->import)([JetSalesBackup::ticket()]))
        ->toThrow(InvalidArgumentException::class, 'Usuário não encontrado: mecenas@seutransfer.com.br');

    expect(Conversation::withLegacy()->count())->toBe(0);
});

it('stops before writing when a file or a column is missing', function () {
    $directory = JetSalesBackup::write([JetSalesBackup::ticket()], []);
    unlink($directory.'/messages.csv');

    expect(fn () => app(ImportJetSalesLegacy::class)->handle($directory))
        ->toThrow(InvalidArgumentException::class, 'Arquivo não encontrado: '.$directory.'/messages.csv');

    JetSalesBackup::writeFile($directory.'/messages.csv', ['id', 'ticketId'], []);

    expect(fn () => app(ImportJetSalesLegacy::class)->handle($directory))
        ->toThrow(InvalidArgumentException::class, 'Coluna obrigatória ausente em messages.csv: body');

    expect(Conversation::withLegacy()->count())->toBe(0);
});

it('skips a ticket with an invalid id or date', function () {
    $report = ($this->import)([
        JetSalesBackup::ticket(['id' => 'abc']),
        JetSalesBackup::ticket(['id' => '700002', 'createdAt' => 'ontem']),
        JetSalesBackup::ticket(['id' => '700003']),
    ]);

    expect(Conversation::legacyOnly()->pluck('jetsales_ticket_id')->all())->toBe([700003])
        ->and($report->ticketsSkipped)->toBe(['invalid_row' => 2]);
});

it('never announces the import in real time', function () {
    Event::fake([ConversationChanged::class, StagesChanged::class]);

    ($this->import)([JetSalesBackup::ticket()]);

    Event::assertNotDispatched(ConversationChanged::class);
    Event::assertNotDispatched(StagesChanged::class);
});

/**
 * @param  array<string, string>  $overrides
 * @return array<string, string>
 */
function legacyMessage(string $id, array $overrides = []): array
{
    return JetSalesBackup::message(['id' => "00000000-0000-4000-8000-{$id}", ...$overrides]);
}

it('imports the messages of a ticket as text, with the JetSales dates', function () {
    $report = ($this->import)([JetSalesBackup::ticket()], [
        legacyMessage('000000000001', ['body' => 'Olá, quero um transfer', 'createdAt' => '2024-03-05T14:31:00.000Z']),
        legacyMessage('000000000002', ['body' => 'Claro, para qual data?', 'fromMe' => 'true', 'ack' => '2', 'createdAt' => '2024-03-05T14:32:10.500Z']),
    ]);

    $messages = Message::query()->where('conversation_id', ($this->legacy)(700001)->id)->orderBy('created_at')->get();

    expect($messages)->toHaveCount(2)
        ->and($messages[0]->type)->toBe(MessageType::Inbound)
        ->and($messages[0]->kind)->toBe(MessageKind::Text)
        ->and($messages[0]->body)->toBe('Olá, quero um transfer')
        ->and($messages[0]->user_id)->toBeNull()
        ->and($messages[0]->sender_name)->toBeNull()
        ->and($messages[0]->jetsales_id)->toBe('00000000-0000-4000-8000-000000000001')
        ->and($messages[0]->created_at->toDateTimeString())->toBe('2024-03-05 14:31:00')
        ->and($messages[0]->updated_at->toDateTimeString())->toBe('2024-03-05 14:31:00')
        ->and($messages[0]->meta)->toBe(['jetsales' => ['media_type' => 'chat', 'ack' => 3]])
        ->and($messages[0]->wamid)->toBeNull()
        ->and($messages[0]->media_path)->toBeNull()
        ->and($messages[1]->type)->toBe(MessageType::Outbound)
        ->and($messages[1]->created_at->toDateTimeString())->toBe('2024-03-05 14:32:10')
        ->and($messages[1]->meta)->toBe(['jetsales' => ['media_type' => 'chat', 'ack' => 2]])
        ->and($report->messagesRead)->toBe(2)
        ->and($report->messagesCreated)->toBe(2)
        ->and($report->messagesAlreadyImported)->toBe(0)
        ->and($report->messagesSkipped)->toBe([]);
});

it('attributes the company messages by their signature', function () {
    $report = ($this->import)([JetSalesBackup::ticket()], [
        legacyMessage('000000000001', ['fromMe' => 'true', 'body' => "*Ingrid - Seu Transfer*:\nBom dia!"]),
        legacyMessage('000000000002', ['fromMe' => 'true', 'body' => "*Ingrid da Seu Transfer*:\nSegue o orçamento"]),
        legacyMessage('000000000003', ['fromMe' => 'true', 'body' => "*Cláudio - Seu Transfer*:\nObrigado pela preferência"]),
        legacyMessage('000000000004', ['fromMe' => 'true', 'body' => "*Vitória - Seu Transfer*:\nBoa tarde"]),
        legacyMessage('000000000005', ['fromMe' => 'true', 'body' => 'Mensagem automática de boas-vindas']),
        legacyMessage('000000000006', ['fromMe' => 'false', 'body' => "*Ingrid - Seu Transfer*:\ncopiei a mensagem de vocês"]),
    ]);

    $byId = Message::query()->get()->keyBy(fn (Message $message): string => substr((string) $message->jetsales_id, -1));

    expect($byId['1']->user_id)->toBe($this->ingrid->id)
        ->and($byId['1']->sender_name)->toBe('Ingrid da Seu Transfer')
        ->and($byId['1']->body)->toBe('Bom dia!')
        ->and($byId['2']->user_id)->toBe($this->ingrid->id)
        ->and($byId['2']->body)->toBe('Segue o orçamento')
        ->and($byId['3']->user_id)->toBe($this->claudio->id)
        ->and($byId['3']->sender_name)->toBe('Claudio CEO da Seu Transfer')
        ->and($byId['4']->user_id)->toBeNull()
        ->and($byId['4']->sender_name)->toBe('Vitória')
        ->and($byId['4']->body)->toBe('Boa tarde')
        ->and($byId['5']->user_id)->toBeNull()
        ->and($byId['5']->sender_name)->toBe('Seu Transfer')
        ->and($byId['5']->body)->toBe('Mensagem automática de boas-vindas')
        ->and($byId['6']->type)->toBe(MessageType::Inbound)
        ->and($byId['6']->sender_name)->toBeNull()
        ->and($byId['6']->body)->toBe("*Ingrid - Seu Transfer*:\ncopiei a mensagem de vocês")
        ->and($report->byAuthor)->toBe([
            'Ingrid da Seu Transfer' => 2,
            'Claudio CEO da Seu Transfer' => 1,
            'Vitória' => 1,
            'Sem assinatura' => 1,
        ]);
});

it('stores media as a labelled line and leaves reactions, revoked and empty messages out', function () {
    $report = ($this->import)([JetSalesBackup::ticket()], [
        legacyMessage('000000000001', ['mediaType' => 'image', 'body' => '', 'mediaUrl' => 'pasta/foto-inventada.jpeg']),
        legacyMessage('000000000002', ['mediaType' => 'ptt', 'body' => '']),
        legacyMessage('000000000003', ['mediaType' => 'application', 'body' => 'voucher-inventado.pdf']),
        legacyMessage('000000000004', ['mediaType' => 'reaction', 'body' => '👍']),
        legacyMessage('000000000005', ['mediaType' => 'revoke', 'body' => '']),
        legacyMessage('000000000006', ['mediaType' => 'chat', 'body' => '']),
    ]);

    $messages = Message::query()->orderBy('jetsales_id')->get();

    expect($messages->pluck('body')->all())->toBe(['[Imagem]', '[Áudio]', "[Documento]\nvoucher-inventado.pdf"])
        ->and($messages->pluck('kind')->unique()->all())->toBe([MessageKind::Text])
        ->and($messages[0]->meta)->toBe(['jetsales' => ['media_type' => 'image', 'ack' => 3]])
        ->and($messages[0]->media_path)->toBeNull()
        ->and($report->messagesCreated)->toBe(3)
        ->and($report->messagesSkipped)->toBe(['reaction' => 1, 'revoked' => 1, 'empty' => 1]);
});

it('follows the ticket, not the contact id of the message', function () {
    ($this->import)([JetSalesBackup::ticket()], [legacyMessage('000000000001', ['contactId' => '599999'])]);

    expect(Message::query()->where('conversation_id', ($this->legacy)(700001)->id)->count())->toBe(1);
});

it('skips the messages it cannot place, with the reason', function () {
    Conversation::factory()->for($this->contact)->create(['jetsales_ticket_id' => 700004, 'jetsales_status' => 'open']);
    $broken = "8611bda3-0000-4000-8000-000000000001;700001;500001;1 pessoa, 1 mala, São\nPaulo\n";

    $report = ($this->import)([
        JetSalesBackup::ticket(),
        JetSalesBackup::ticket(['id' => '700002', 'contactId' => '599999']),
        JetSalesBackup::ticket(['id' => '700004']),
    ], [
        legacyMessage('000000000001'),
        legacyMessage('000000000002', ['ticketId' => '700002']),
        legacyMessage('000000000003', ['ticketId' => '799999']),
        legacyMessage('000000000004', ['ticketId' => '700004']),
        JetSalesBackup::message(['id' => 'nao-e-uuid']),
        legacyMessage('000000000005', ['createdAt' => 'ontem']),
    ], raw: $broken);

    expect(Message::query()->count())->toBe(1)
        ->and($report->messagesRead)->toBe(6)
        ->and($report->messagesCreated)->toBe(1)
        ->and($report->messagesSkipped)->toBe([
            'ticket_skipped' => 1,
            'ticket_not_found' => 1,
            'ticket_on_board' => 1,
            'invalid_row' => 2,
            'malformed_line' => 2,
        ]);
});

it('fills the last message of the conversation and closes an open ticket at it', function () {
    ($this->import)([
        JetSalesBackup::ticket(['status' => 'open', 'closedAt' => '', 'updatedAt' => '2024-03-20T00:00:00.000Z']),
        JetSalesBackup::ticket(['id' => '700002']),
    ], [
        legacyMessage('000000000002', ['fromMe' => 'true', 'body' => "*Ingrid - Seu Transfer*:\n".str_repeat('Texto longo. ', 20), 'createdAt' => '2024-03-08T18:00:00.000Z']),
        legacyMessage('000000000001', ['body' => 'primeira', 'createdAt' => '2024-03-05T14:31:00.000Z']),
        legacyMessage('000000000003', ['ticketId' => '700002', 'body' => 'única', 'createdAt' => '2024-03-05T15:00:00.000Z']),
    ]);

    $open = ($this->legacy)(700001);
    $closed = ($this->legacy)(700002);

    expect($open->last_message_at->toDateTimeString())->toBe('2024-03-08 18:00:00')
        ->and($open->last_message_preview)->toStartWith('Texto longo. Texto longo.')
        ->and(mb_strlen((string) $open->last_message_preview))->toBeLessThanOrEqual(123)
        ->and($open->closed_at->toDateTimeString())->toBe('2024-03-08 18:00:00')
        ->and($closed->last_message_preview)->toBe('única')
        ->and($closed->closed_at->toDateTimeString())->toBe('2024-03-06 09:00:00');
});

it('keeps a ticket without messages with no preview, closed at its last update', function () {
    ($this->import)([JetSalesBackup::ticket(['status' => 'open', 'closedAt' => '', 'updatedAt' => '2024-03-07T08:15:00.000Z'])], []);

    $conversation = ($this->legacy)(700001);

    expect($conversation->last_message_preview)->toBeNull()
        ->and($conversation->last_message_at)->toBeNull()
        ->and($conversation->closed_at->toDateTimeString())->toBe('2024-03-07 08:15:00');
});

it('adds only the new messages on a second run and never rewrites an imported one', function () {
    $tickets = [JetSalesBackup::ticket(['status' => 'open', 'closedAt' => ''])];
    $first = [
        legacyMessage('000000000001', ['body' => 'primeira', 'createdAt' => '2024-03-05T14:31:00.000Z']),
        legacyMessage('000000000002', ['body' => 'segunda', 'createdAt' => '2024-03-05T14:35:00.000Z']),
    ];
    ($this->import)($tickets, $first);
    Message::query()->where('jetsales_id', '00000000-0000-4000-8000-000000000001')->update(['body' => 'editada no Lara Atende']);

    $same = ($this->import)($tickets, $first);

    expect($same->messagesCreated)->toBe(0)
        ->and($same->messagesAlreadyImported)->toBe(2)
        ->and(Message::query()->count())->toBe(2);

    $newer = ($this->import)($tickets, [...$first, legacyMessage('000000000003', ['body' => 'terceira', 'createdAt' => '2024-03-09T10:00:00.000Z'])]);

    $conversation = ($this->legacy)(700001);

    expect($newer->messagesCreated)->toBe(1)
        ->and($newer->messagesAlreadyImported)->toBe(2)
        ->and(Message::query()->count())->toBe(3)
        ->and(Message::query()->where('jetsales_id', '00000000-0000-4000-8000-000000000001')->value('body'))->toBe('editada no Lara Atende')
        ->and($conversation->last_message_preview)->toBe('terceira')
        ->and($conversation->closed_at->toDateTimeString())->toBe('2024-03-09 10:00:00');
});

it('ends the same after an interrupted run is repeated with the whole file', function () {
    $tickets = [JetSalesBackup::ticket(['status' => 'open', 'closedAt' => '']), JetSalesBackup::ticket(['id' => '700002'])];
    $messages = [];

    foreach (range(1, 30) as $number) {
        $messages[] = legacyMessage(sprintf('%012d', $number), [
            'ticketId' => $number % 2 === 0 ? '700001' : '700002',
            'body' => "mensagem {$number}",
            'createdAt' => sprintf('2024-03-05T15:%02d:00.000Z', $number),
        ]);
    }

    ($this->import)($tickets, array_slice($messages, 0, 13));
    ($this->import)($tickets, $messages);

    expect(Message::query()->count())->toBe(30)
        ->and(Message::query()->distinct()->count('jetsales_id'))->toBe(30)
        ->and(($this->legacy)(700001)->last_message_preview)->toBe('mensagem 30')
        ->and(($this->legacy)(700001)->closed_at->toDateTimeString())->toBe('2024-03-05 15:30:00')
        ->and(($this->legacy)(700002)->last_message_preview)->toBe('mensagem 29');
});

it('imports the same message id only once when the file repeats it', function () {
    $report = ($this->import)([JetSalesBackup::ticket()], [legacyMessage('000000000001'), legacyMessage('000000000001')]);

    expect(Message::query()->count())->toBe(1)
        ->and($report->messagesCreated)->toBe(1)
        ->and($report->messagesAlreadyImported)->toBe(1);
});

it('writes no message in a dry run and reports the same numbers', function () {
    $tickets = [JetSalesBackup::ticket()];
    $messages = [
        legacyMessage('000000000001'),
        legacyMessage('000000000002', ['fromMe' => 'true', 'body' => "*Aliah da Seu Transfer*:\nOlá"]),
        legacyMessage('000000000003', ['mediaType' => 'reaction', 'body' => '❤']),
    ];

    $dry = ($this->import)($tickets, $messages, dryRun: true);

    expect(Message::query()->count())->toBe(0);

    $real = ($this->import)($tickets, $messages);

    expect((array) $dry)->toBe((array) $real)
        ->and(Message::query()->count())->toBe(2);
});

it('counts already imported messages in a dry run over an imported backup', function () {
    $tickets = [JetSalesBackup::ticket()];
    ($this->import)($tickets, [legacyMessage('000000000001')]);

    $dry = ($this->import)($tickets, [legacyMessage('000000000001'), legacyMessage('000000000002')], dryRun: true);

    expect($dry->messagesAlreadyImported)->toBe(1)
        ->and($dry->messagesCreated)->toBe(1)
        ->and($dry->ticketsUpdated)->toBe(1)
        ->and(Message::query()->count())->toBe(1);
});

it('creates the contact from contacts.csv when the ticket belongs to a contact newer than the contacts import', function () {
    $report = ($this->import)(
        [JetSalesBackup::ticket(['id' => '700050', 'contactId' => '500050'])],
        [legacyMessage('000000000001', ['ticketId' => '700050'])],
        contacts: [JetSalesBackup::contact()],
    );

    $contact = Contact::query()->where('jetsales_id', 500050)->firstOrFail();

    expect($contact->name)->toBe('Paula Inventada')
        ->and($contact->phone)->toBe('+5511987650050')
        ->and($contact->source)->toBe(ContactSource::JetSales)
        ->and($contact->created_at->toDateTimeString())->toBe('2026-11-09 13:20:00')
        ->and(($this->legacy)(700050)->contact_id)->toBe($contact->id)
        ->and(Message::query()->count())->toBe(1)
        ->and($report->contactsCreated)->toBe(1)
        ->and($report->contactsLinked)->toBe(0)
        ->and($report->ticketsCreated)->toBe(1)
        ->and($report->ticketsSkipped)->toBe([]);
});

it('links the ticket to a contact that already exists with the same phone', function () {
    $existing = Contact::factory()->create(['name' => 'Paula do WhatsApp', 'phone' => '+5511987650050']);

    $report = ($this->import)(
        [JetSalesBackup::ticket(['id' => '700050', 'contactId' => '500050'])],
        contacts: [JetSalesBackup::contact()],
    );

    expect(Contact::query()->count())->toBe(2)
        ->and($existing->fresh()->jetsales_id)->toBe(500050)
        ->and($existing->fresh()->name)->toBe('Paula do WhatsApp')
        ->and(($this->legacy)(700050)->contact_id)->toBe($existing->id)
        ->and($report->contactsCreated)->toBe(0)
        ->and($report->contactsLinked)->toBe(1);
});

it('leaves the contacts already imported as they are', function () {
    $this->contact->update(['jetsales_data' => [['id' => '500001', 'name' => 'Marina Exemplo', 'tags' => 'VIP']]]);

    $report = ($this->import)(
        [JetSalesBackup::ticket()],
        contacts: [JetSalesBackup::contact(['id' => '500001', 'name' => 'Outro Nome', 'number' => '5511900000000'])],
    );

    expect(Contact::query()->count())->toBe(1)
        ->and($this->contact->fresh()->name)->toBe('Marina Exemplo')
        ->and($this->contact->fresh()->jetsales_data)->toBe([['id' => '500001', 'name' => 'Marina Exemplo', 'tags' => 'VIP']])
        ->and($report->contactsCreated)->toBe(0)
        ->and($report->contactsLinked)->toBe(0)
        ->and($report->ticketsCreated)->toBe(1);
});

it('ignores groups and invalid phones of contacts.csv, and their tickets', function () {
    $report = ($this->import)(
        [
            JetSalesBackup::ticket(['id' => '700060', 'contactId' => '500060']),
            JetSalesBackup::ticket(['id' => '700061', 'contactId' => '500061']),
        ],
        contacts: [
            JetSalesBackup::contact(['id' => '500060', 'number' => '120363000000000001', 'isGroup' => 'true', 'name' => 'Grupo Inventado']),
            JetSalesBackup::contact(['id' => '500061', 'number' => '123', 'name' => 'Telefone Ruim']),
        ],
    );

    expect(Contact::query()->count())->toBe(1)
        ->and(Conversation::withLegacy()->count())->toBe(0)
        ->and($report->contactsSkipped)->toBe(['group' => 1, 'invalid_phone' => 1])
        ->and($report->ticketsSkipped)->toBe(['contact_not_found' => 2]);
});

it('reports the same numbers in a dry run that would create contacts, writing nothing', function () {
    $tickets = [JetSalesBackup::ticket(['id' => '700050', 'contactId' => '500050'])];
    $messages = [legacyMessage('000000000001', ['ticketId' => '700050'])];
    $contacts = [JetSalesBackup::contact(), JetSalesBackup::contact(['id' => '500060', 'isGroup' => 'true', 'number' => '120363000000000001'])];

    $dry = ($this->import)($tickets, $messages, dryRun: true, contacts: $contacts);

    expect(Contact::query()->count())->toBe(1)
        ->and(Conversation::withLegacy()->count())->toBe(0)
        ->and($dry->contactsCreated)->toBe(1)
        ->and($dry->ticketsCreated)->toBe(1)
        ->and($dry->messagesCreated)->toBe(1);

    $real = ($this->import)($tickets, $messages, contacts: $contacts);

    expect((array) $dry)->toBe((array) $real);
});

it('settles the last message of every ticket when a run that died before the end is repeated', function () {
    $tickets = [JetSalesBackup::ticket(), JetSalesBackup::ticket(['id' => '700002', 'status' => 'open', 'closedAt' => ''])];
    $messages = [
        legacyMessage('000000000001', ['body' => 'primeira', 'createdAt' => '2024-03-05T14:31:00.000Z']),
        legacyMessage('000000000002', ['body' => 'última do fechado', 'createdAt' => '2024-03-05T16:00:00.000Z']),
        legacyMessage('000000000003', ['ticketId' => '700002', 'body' => 'última do aberto', 'createdAt' => '2024-03-07T10:00:00.000Z']),
    ];
    ($this->import)($tickets, $messages);

    // What a killed process leaves behind: every message stored, no conversation finished.
    Conversation::legacyOnly()->toBase()->update(['last_message_at' => null, 'last_message_preview' => null]);

    $report = ($this->import)($tickets, $messages);

    expect($report->messagesCreated)->toBe(0)
        ->and(($this->legacy)(700001)->last_message_preview)->toBe('última do fechado')
        ->and(($this->legacy)(700001)->last_message_at->toDateTimeString())->toBe('2024-03-05 16:00:00')
        ->and(($this->legacy)(700001)->closed_at->toDateTimeString())->toBe('2024-03-06 09:00:00')
        ->and(($this->legacy)(700002)->last_message_preview)->toBe('última do aberto')
        ->and(($this->legacy)(700002)->closed_at->toDateTimeString())->toBe('2024-03-07 10:00:00');
});

it('stores the messages in the order they were sent, even within the same second', function () {
    ($this->import)([JetSalesBackup::ticket(), JetSalesBackup::ticket(['id' => '700002'])], [
        legacyMessage('000000000001', ['body' => 'terceira', 'createdAt' => '2024-03-05T14:31:00.900Z']),
        legacyMessage('000000000002', ['ticketId' => '700002', 'body' => 'de outro atendimento', 'createdAt' => '2024-03-05T14:31:00.500Z']),
        legacyMessage('000000000003', ['body' => 'primeira', 'createdAt' => '2024-03-05T14:31:00.100Z']),
        legacyMessage('000000000004', ['body' => 'quarta', 'createdAt' => '2024-03-05T14:32:00.000Z']),
        legacyMessage('000000000005', ['body' => 'segunda', 'createdAt' => '2024-03-05T14:31:00.450Z']),
    ]);

    $bodies = Message::query()->where('conversation_id', ($this->legacy)(700001)->id)->orderBy('created_at')->orderBy('id')->pluck('body')->all();

    expect($bodies)->toBe(['primeira', 'segunda', 'terceira', 'quarta']);
});
