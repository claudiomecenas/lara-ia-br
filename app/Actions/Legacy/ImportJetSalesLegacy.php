<?php

namespace App\Actions\Legacy;

use App\Actions\Contacts\ImportJetSalesContacts;
use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Models\Stage;
use App\Models\User;
use App\Support\JetSales\JetSalesContactRow;
use App\Support\JetSales\LegacyCsv;
use App\Support\JetSales\LegacyImportReport;
use App\Support\JetSales\LegacyMessageText;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Imports the JetSales backup (tickets.csv and messages.csv) as legacy conversations: an archive
 * outside the operation, shown in the contact history and in the Legado menu. Running it again with
 * a newer backup refreshes the tickets and adds the new messages; nothing is duplicated or removed.
 * It writes straight to the tables: no model events, so nothing is announced in real time.
 */
class ImportJetSalesLegacy
{
    public const array TICKET_COLUMNS = ['id', 'contactId', 'status', 'userId', 'queueId', 'createdAt', 'updatedAt', 'closedAt'];

    public const array MESSAGE_COLUMNS = ['id', 'ticketId', 'body', 'fromMe', 'mediaType', 'ack', 'createdAt'];

    public const array CONTACT_COLUMNS = ['id', 'name', 'number', 'isGroup', 'createdAt'];

    public const string NO_ASSIGNEE = 'Sem responsável';

    public const string NO_SIGNATURE = 'Sem assinatura';

    public const int BATCH = 1000;

    public const int PREVIEW_LENGTH = 120;

    /** Ticket states kept while the messages are read; positive values are conversation ids. */
    private const int TICKET_NEW_IN_DRY_RUN = 0;

    private const int TICKET_SKIPPED = -1;

    private const int TICKET_ON_BOARD = -2;

    private LegacyImportReport $report;

    private bool $dryRun = false;

    /** @var array<string, Stage> lowercase stage name => stage */
    private array $stages = [];

    /** @var array<string, User> e-mail => user */
    private array $users = [];

    /** @var array<int, int> JetSales ticket id => conversation id or one of the TICKET_* states */
    private array $tickets = [];

    /** @var array<int, true> JetSales contact ids a dry run would create or link (nothing is written) */
    private array $contactsInDryRun = [];

    /** @var array<int, true> legacy conversations whose ticket has no closing date: they close at the last message */
    private array $openEnded = [];

    public function __construct(private ImportJetSalesContacts $importContacts) {}

    /**
     * @throws InvalidArgumentException missing file or column, stage or user not found
     * @throws QueryException database failure in the middle of the load; what was written stays, and a new run resumes
     */
    public function handle(string $directory, bool $dryRun = false): LegacyImportReport
    {
        $directory = rtrim($directory, '/');
        $ticketsCsv = new LegacyCsv($directory.'/tickets.csv', self::TICKET_COLUMNS);
        $messagesCsv = new LegacyCsv($directory.'/messages.csv', self::MESSAGE_COLUMNS);
        $contactsCsv = is_file($directory.'/contacts.csv') ? new LegacyCsv($directory.'/contacts.csv', self::CONTACT_COLUMNS) : null;

        $this->report = new LegacyImportReport;
        $this->dryRun = $dryRun;
        $this->tickets = [];
        $this->openEnded = [];
        $this->contactsInDryRun = [];
        $this->resolveStages();
        $this->resolveUsers();

        if ($contactsCsv !== null) {
            $this->importMissingContacts($contactsCsv);
        }

        $this->importTickets($ticketsCsv);
        $this->importMessages($messagesCsv);
        $this->finishConversations();

        return $this->report;
    }

    /**
     * The contacts were imported before (phase 8), and the JetSales stays in use until the cutover:
     * the backup may bring contacts Lara Atende does not know. Only those go through the contacts
     * import, with its rules (groups and invalid phones out, same phone links to the existing
     * contact). Known ids are never fed again: their stored JetSales rows hold more columns.
     */
    private function importMissingContacts(LegacyCsv $csv): void
    {
        $known = $this->contactsByJetSalesId();
        $rows = [];

        foreach ($csv->rows() as $row) {
            if (! ctype_digit($row['id']) || isset($known[(int) $row['id']])) {
                continue;
            }

            // The contacts import reads the creation date as the spreadsheet export brings it: an Excel serial.
            $createdAt = self::date($row['createdAt']);
            $row = [...$row, 'pushname' => null, 'createdAt' => $createdAt === null ? null : (string) ($createdAt->getTimestamp() / 86400 + 25569)];
            $rows[] = $row;

            if ($this->dryRun && JetSalesContactRow::from($row)->skipReason === null) {
                $this->contactsInDryRun[(int) $row['id']] = true;
            }
        }

        if ($rows === []) {
            return;
        }

        $report = $this->importContacts->handle($rows, $this->dryRun);

        $this->report->contactsCreated = $report->created;
        $this->report->contactsLinked = $report->enriched + $report->alreadyImported;

        foreach ($report->skipped as $reason => $numbers) {
            LegacyImportReport::count($this->report->contactsSkipped, $reason, count($numbers));
        }
    }

    private function importTickets(LegacyCsv $csv): void
    {
        $contacts = $this->contactsByJetSalesId();
        $existing = $this->existingTickets();

        foreach ($csv->rows() as $row) {
            $this->report->ticketsRead++;

            $ticketId = ctype_digit($row['id']) ? (int) $row['id'] : null;
            $openedAt = self::date($row['createdAt']);
            $updatedAt = self::date($row['updatedAt']) ?? $openedAt;

            if ($ticketId === null || $openedAt === null || $updatedAt === null) {
                LegacyImportReport::count($this->report->ticketsSkipped, 'invalid_row');

                continue;
            }

            if (($existing[$ticketId]['is_legacy'] ?? true) === false) {
                $this->report->ticketsOnBoard++;
                $this->tickets[$ticketId] = self::TICKET_ON_BOARD;

                continue;
            }

            $jetsalesContactId = ctype_digit($row['contactId']) ? (int) $row['contactId'] : null;
            $contactId = $jetsalesContactId === null ? null : ($contacts[$jetsalesContactId] ?? (isset($this->contactsInDryRun[$jetsalesContactId]) ? 0 : null));

            if ($contactId === null) {
                LegacyImportReport::count($this->report->ticketsSkipped, 'contact_not_found');
                $this->tickets[$ticketId] = self::TICKET_SKIPPED;

                continue;
            }

            $stage = $this->stageFor($row['queueId']);
            $assignee = $this->assigneeFor($row['userId']);
            $status = $row['status'] === '' ? 'closed' : $row['status'];

            // Without a closing date the archive closes at the last message; `finishConversations` settles it.
            $closingDate = self::date($row['closedAt']);
            $closedAt = $closingDate ?? $updatedAt;

            $attributes = [
                'contact_id' => $contactId,
                'stage_id' => $stage->id,
                'assigned_user_id' => $assignee?->id,
                'opened_at' => $openedAt,
                'closed_at' => $closedAt,
                'jetsales_status' => $status,
                'jetsales_data' => json_encode(array_diff_key($row, ['lastMessage' => true]), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ];

            LegacyImportReport::count($this->report->byStage, $stage->name);
            LegacyImportReport::count($this->report->byAssignee, $assignee === null ? self::NO_ASSIGNEE : $assignee->name);
            LegacyImportReport::count($this->report->byStatus, $status);

            if (isset($existing[$ticketId])) {
                $this->report->ticketsUpdated++;
                $this->tickets[$ticketId] = $existing[$ticketId]['id'];

                if (! $this->dryRun) {
                    // Still legacy at this very moment: a conversation promoted meanwhile is never closed again.
                    DB::table('conversations')->where('id', $existing[$ticketId]['id'])->where('is_legacy', true)->update($attributes);
                }

                if ($closingDate === null) {
                    $this->openEnded[$existing[$ticketId]['id']] = true;
                }

                continue;
            }

            $this->report->ticketsCreated++;

            if ($this->dryRun) {
                $this->tickets[$ticketId] = self::TICKET_NEW_IN_DRY_RUN;
                $existing[$ticketId] = ['id' => self::TICKET_NEW_IN_DRY_RUN, 'is_legacy' => true];

                continue;
            }

            $conversationId = (int) DB::table('conversations')->insertGetId([
                ...$attributes,
                'position' => 0,
                'unread_count' => 0,
                'closed_by_ai' => false,
                'is_simulation' => false,
                'is_legacy' => true,
                'jetsales_ticket_id' => $ticketId,
                'created_at' => $openedAt,
            ]);

            $this->tickets[$ticketId] = $conversationId;
            $existing[$ticketId] = ['id' => $conversationId, 'is_legacy' => true];

            if ($closingDate === null) {
                $this->openEnded[$conversationId] = true;
            }
        }
    }

    private function importMessages(LegacyCsv $csv): void
    {
        $batch = [];

        // In sending order, so the ids grow with time: the JetSales exports by message id (random), the
        // dates are stored without the milliseconds and the screens break ties by id.
        foreach ($csv->rowsSortedBy('createdAt') as $row) {
            $this->report->messagesRead++;

            $state = ctype_digit($row['ticketId']) ? ($this->tickets[(int) $row['ticketId']] ?? null) : null;
            $reason = match ($state) {
                null => 'ticket_not_found',
                self::TICKET_SKIPPED => 'ticket_skipped',
                self::TICKET_ON_BOARD => 'ticket_on_board',
                default => null,
            };

            $sentAt = self::date($row['createdAt']);
            $id = Str::lower(trim($row['id']));

            if ($reason === null && ($sentAt === null || ! Str::isUuid($id))) {
                $reason = 'invalid_row';
            }

            $fromMe = $row['fromMe'] === 'true';
            $text = LegacyMessageText::parse($row['body'], $fromMe, trim($row['mediaType']));
            $reason ??= $text->skip;

            if ($reason !== null || $state === null || $sentAt === null) {
                LegacyImportReport::count($this->report->messagesSkipped, $reason ?? 'invalid_row');

                continue;
            }

            [$userId, $senderName] = $fromMe ? $this->authorOf($text->signature) : [null, null];

            if (isset($batch[$id])) {
                $this->report->messagesAlreadyImported++;

                continue;
            }

            $batch[$id] = [
                'conversation_id' => $state,
                'type' => ($fromMe ? MessageType::Outbound : MessageType::Inbound)->value,
                'kind' => MessageKind::Text->value,
                'user_id' => $userId,
                'sender_name' => $senderName,
                'body' => str_replace(' ', '', mb_scrub($text->body, 'UTF-8')),
                'meta' => json_encode(['jetsales' => ['media_type' => trim($row['mediaType']), 'ack' => (int) $row['ack']]], JSON_THROW_ON_ERROR),
                'jetsales_id' => $id,
                'created_at' => $sentAt,
                'updated_at' => $sentAt,
            ];

            if (count($batch) >= self::BATCH) {
                $this->storeMessages($batch);
                $batch = [];
            }
        }

        $this->storeMessages($batch);

        LegacyImportReport::count($this->report->messagesSkipped, 'malformed_line', $csv->malformed);
    }

    /**
     * @param  array<string, array<string, mixed>>  $batch  JetSales message id => row
     */
    private function storeMessages(array $batch): void
    {
        if ($batch === []) {
            return;
        }

        $imported = DB::table('messages')->whereIn('jetsales_id', array_keys($batch))->pluck('jetsales_id')->all();
        $new = array_diff_key($batch, array_flip(array_map(strval(...), $imported)));

        $this->report->messagesAlreadyImported += count($batch) - count($new);
        $this->report->messagesCreated += count($new);

        if ($this->dryRun || $new === []) {
            return;
        }

        DB::table('messages')->insert(array_values($new));
    }

    /**
     * Who sent a company message: the user of a known signature, the name as it came for a former
     * attendant, or the company itself when there is no signature.
     *
     * @return array{0: int|null, 1: string}
     */
    private function authorOf(?string $signature): array
    {
        if ($signature === null) {
            LegacyImportReport::count($this->report->byAuthor, self::NO_SIGNATURE);

            return [null, self::text('company_sender')];
        }

        $email = self::map('signatures')[LegacyMessageText::signatureKey($signature)] ?? null;

        if ($email === null) {
            LegacyImportReport::count($this->report->byAuthor, $signature);

            return [null, $signature];
        }

        $user = $this->users[$email];
        LegacyImportReport::count($this->report->byAuthor, $user->name);

        return [$user->id, $user->name];
    }

    /**
     * Last message of every legacy conversation of this backup, and the closing date of the tickets
     * the JetSales had not closed: the archive ends at its last message. Every conversation is
     * visited, not only the ones that got messages now: a run that died before this step left
     * its messages stored and its conversations unfinished.
     */
    private function finishConversations(): void
    {
        if ($this->dryRun) {
            return;
        }

        $activity = [MessageType::Inbound->value, MessageType::Outbound->value, MessageType::Ai->value];

        $legacy = array_values(array_unique(array_filter($this->tickets, fn (int $state): bool => $state > 0)));

        foreach (array_chunk($legacy, self::BATCH) as $conversationIds) {
            $last = DB::table('messages')
                ->whereIn('conversation_id', $conversationIds)
                ->whereIn('type', $activity)
                ->selectRaw('distinct on (conversation_id) conversation_id, body, created_at')
                ->orderBy('conversation_id')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get();

            foreach ($last as $message) {
                $conversationId = (int) $message->conversation_id;

                DB::table('conversations')->where('id', $conversationId)->where('is_legacy', true)->update([
                    'last_message_at' => $message->created_at,
                    'last_message_preview' => Str::limit((string) $message->body, self::PREVIEW_LENGTH),
                    ...(isset($this->openEnded[$conversationId]) ? ['closed_at' => $message->created_at] : []),
                ]);
            }
        }
    }

    private function resolveStages(): void
    {
        $byName = [];

        foreach (Stage::query()->orderBy('id')->get() as $stage) {
            $byName[mb_strtolower($stage->name)] ??= $stage;
        }

        $this->stages = [];

        foreach ([...array_values(self::map('queues')), self::text('other_queues_stage'), self::text('no_queue_stage')] as $name) {
            $key = mb_strtolower($name);

            if (! isset($byName[$key])) {
                throw new InvalidArgumentException("Etapa não encontrada: {$name}");
            }

            $this->stages[$key] = $byName[$key];
        }
    }

    private function resolveUsers(): void
    {
        $this->users = [];

        foreach (array_unique([...array_values(self::map('users')), ...array_values(self::map('signatures'))]) as $email) {
            $user = User::query()->where('email', $email)->first();

            if ($user === null) {
                throw new InvalidArgumentException("Usuário não encontrado: {$email}");
            }

            $this->users[$email] = $user;
        }
    }

    private function stageFor(string $queueId): Stage
    {
        $name = match (true) {
            trim($queueId) === '' => self::text('no_queue_stage'),
            default => self::map('queues')[trim($queueId)] ?? self::text('other_queues_stage'),
        };

        return $this->stages[mb_strtolower($name)];
    }

    private function assigneeFor(string $userId): ?User
    {
        $email = self::map('users')[trim($userId)] ?? null;

        return $email === null ? null : $this->users[$email];
    }

    /**
     * JetSales contact id => contact id, from the jetsales_id column and from every row kept in
     * jetsales_data (a contact may hold two merged JetSales rows). Trashed contacts included.
     *
     * @return array<int, int>
     */
    private function contactsByJetSalesId(): array
    {
        $map = [];

        $kept = DB::cursor(<<<'SQL'
            select contacts.id, element->>'id' as jetsales_id
            from contacts
            cross join lateral jsonb_array_elements(contacts.jetsales_data) as element
            where contacts.is_simulation = false
              and jsonb_typeof(contacts.jetsales_data) = 'array'
              and jsonb_typeof(element) = 'object'
            SQL);

        foreach ($kept as $contact) {
            if (is_numeric($contact->jetsales_id)) {
                $map[(int) $contact->jetsales_id] = (int) $contact->id;
            }
        }

        foreach (DB::table('contacts')->where('is_simulation', false)->whereNotNull('jetsales_id')->select(['id', 'jetsales_id'])->cursor() as $contact) {
            $map[(int) $contact->jetsales_id] = (int) $contact->id;
        }

        return $map;
    }

    /**
     * @return array<int, array{id: int, is_legacy: bool}> JetSales ticket id => its conversation
     */
    private function existingTickets(): array
    {
        $map = [];

        foreach (DB::table('conversations')->whereNotNull('jetsales_ticket_id')->select(['id', 'jetsales_ticket_id', 'is_legacy'])->cursor() as $conversation) {
            $map[(int) $conversation->jetsales_ticket_id] = ['id' => (int) $conversation->id, 'is_legacy' => (bool) $conversation->is_legacy];
        }

        return $map;
    }

    private static function date(string $value): ?CarbonImmutable
    {
        if (trim($value) === '' || preg_match('/^\d{4}-\d{2}-\d{2}T/', $value) !== 1) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->utc();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, string>
     */
    private static function map(string $key): array
    {
        $map = [];

        foreach ((array) config("jetsales.{$key}") as $from => $to) {
            if (is_string($to)) {
                $map[(string) $from] = $to;
            }
        }

        return $map;
    }

    private static function text(string $key): string
    {
        $value = config("jetsales.{$key}");

        return is_string($value) ? $value : '';
    }
}
