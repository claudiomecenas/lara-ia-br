<?php

namespace App\Actions\Contacts;

use App\Enums\ContactEmailSource;
use App\Enums\ContactPhoneKind;
use App\Enums\ContactSource;
use App\Enums\LaraTransferPhoneIssue;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Models\ContactPhone;
use App\Models\Conversation;
use App\Services\LaraTransfer\LaraTransferClient;
use App\Services\LaraTransfer\LaraTransferClientRow;
use App\Services\LaraTransfer\LaraTransferUnavailable;
use App\Support\BrazilianStates;
use App\Support\ContactEmails;
use App\Support\ContactPhones;
use App\Support\EmailExtractor;
use App\Support\LaraTransferSyncReport;
use App\Support\PhoneNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Marks the contacts that are LaraTransfer clients (id, trips, type), creating the missing ones and
 * adding the client's email to the list. Reads every page before writing: a network failure must never
 * take the mark away. Nothing here is broadcast, raises an alert or writes a note: contacts are not
 * observed and no conversation is touched.
 *
 * A client whose mark is already on a contact keeps it there: an old number of that contact is still
 * the same person, and a phone changed at LaraTransfer becomes a phone change here when nobody else
 * has the new number (a possible duplicate, left to the team, when someone does).
 *
 * @phpstan-type Decision array{row: LaraTransferClientRow, contactId: int|null, extra: array<string, mixed>, changePhone: bool}
 */
class SyncLaraTransferClients
{
    private const int CHUNK = 200;

    /** Values per `whereIn` of the decision pass. */
    private const int LOOKUP = 1000;

    /** The phone correction state, meaningless once LaraTransfer agrees or the contact is no client. */
    private const array PHONE_STATE_CLEARED = [
        'laratransfer_phone_pending_at' => null,
        'laratransfer_phone_issue' => null,
        'laratransfer_phone_conflict_contact_id' => null,
    ];

    private const array CLEARED = [
        'laratransfer_client_id' => null,
        'laratransfer_transfers' => null,
        'laratransfer_client_type' => null,
        'laratransfer_synced_at' => null,
        ...self::PHONE_STATE_CLEARED,
    ];

    public function __construct(private readonly LaraTransferClient $client) {}

    /**
     * @throws LaraTransferUnavailable read failure or suspicious empty list; nothing is written
     */
    public function handle(bool $dryRun = false): LaraTransferSyncReport
    {
        $rows = $this->readAll();

        if ($rows === [] && Contact::withTrashed()->client()->exists()) {
            throw new LaraTransferUnavailable('LaraTransfer devolveu zero clientes; nada foi alterado.');
        }

        $report = new LaraTransferSyncReport;
        $report->read = count($rows);
        $kept = $this->dedupe($rows, $report);

        if ($dryRun) {
            // Same code path as the real run, undone at the end: the numbers cannot drift apart.
            DB::beginTransaction();
        }

        try {
            $this->write($kept, $report);
        } finally {
            if ($dryRun) {
                DB::rollBack();
            }
        }

        return $report;
    }

    /**
     * @return list<LaraTransferClientRow>
     */
    private function readAll(): array
    {
        $first = $this->client->clientsPage(1);
        $rows = $first->rows;

        for ($page = 2; $page <= $first->lastPage; $page++) {
            array_push($rows, ...$this->client->clientsPage($page)->rows);
        }

        if ($first->total > 0 && count($rows) < $first->total * 0.9) {
            throw new LaraTransferUnavailable(sprintf('LaraTransfer devolveu %d de %d clientes; nada foi alterado.', count($rows), $first->total));
        }

        return $rows;
    }

    /**
     * One client per canonical phone (most trips, then lowest id) and per LaraTransfer id.
     *
     * @param  list<LaraTransferClientRow>  $rows
     * @return list<LaraTransferClientRow>
     */
    private function dedupe(array $rows, LaraTransferSyncReport $report): array
    {
        /** @var array<string, list<LaraTransferClientRow>> $byPhone */
        $byPhone = [];

        foreach ($rows as $row) {
            if ($row->phone === null) {
                $report->invalidPhone++;

                continue;
            }

            $byPhone[$row->phone][] = $row;
        }

        $kept = $seenIds = [];

        foreach ($byPhone as $candidates) {
            usort($candidates, fn (LaraTransferClientRow $a, LaraTransferClientRow $b): int => [$b->transfers, $a->id] <=> [$a->transfers, $b->id]);
            $report->duplicatePhone += count($candidates) - 1;
            $row = $candidates[0];

            // A client listed twice (the list changed between pages) is written once.
            if (isset($seenIds[$row->id])) {
                continue;
            }

            $seenIds[$row->id] = true;
            $kept[] = $row;
        }

        return $kept;
    }

    /**
     * @param  list<LaraTransferClientRow>  $rows
     */
    private function write(array $rows, LaraTransferSyncReport $report): void
    {
        $now = CarbonImmutable::now();

        foreach (array_chunk($this->decide($rows, $report), self::CHUNK) as $chunk) {
            DB::transaction(fn () => $this->writeChunk($chunk, $report, $now));
        }

        $this->unmarkMissing(array_map(fn (LaraTransferClientRow $row): int => $row->id, $rows), $report);
    }

    /**
     * Links every client of the run to a contact before anything is written, so that a contact that
     * already holds a client keeps it (rule 1 beats every other match). Everything is read in bulk.
     *
     * @param  list<LaraTransferClientRow>  $rows
     * @return list<Decision>
     */
    private function decide(array $rows, LaraTransferSyncReport $report): array
    {
        $phones = array_map(fn (LaraTransferClientRow $row): string => (string) $row->phone, $rows);

        // Real holders out of the trash; a trashed holder follows the old rules (pass B).
        /** @var array<int, Contact> $holders */
        $holders = [];

        foreach (array_chunk(array_map(fn (LaraTransferClientRow $row): int => $row->id, $rows), self::LOOKUP) as $ids) {
            Contact::query()->real()->whereIn('laratransfer_client_id', $ids)->get()
                ->each(function (Contact $holder) use (&$holders): void {
                    $holders[(int) $holder->laratransfer_client_id] = $holder;
                });
        }

        // Primary phones, trash and simulations included: contacts.phone is unique across all of them.
        /** @var array<string, Contact> $byPhone */
        $byPhone = [];
        // Other numbers of real contacts out of the trash (contact_phones.phone is unique).
        /** @var array<string, int> $otherNumbers */
        $otherNumbers = [];

        foreach (array_chunk($phones, self::LOOKUP) as $chunk) {
            Contact::withTrashed()->whereIn('phone', $chunk)->get()
                ->each(function (Contact $contact) use (&$byPhone): void {
                    $byPhone[$contact->phone] = $contact;
                });

            foreach (ContactPhone::query()->whereIn('phone', $chunk)->whereHas('contact', fn (Builder $query) => $query->real())->pluck('contact_id', 'phone') as $phone => $contactId) {
                $otherNumbers[(string) $phone] = (int) $contactId;
            }
        }

        /** @var array<int, true> $withOpenConversation */
        $withOpenConversation = [];

        foreach (array_chunk(array_map(fn (Contact $holder): int => $holder->id, array_values($holders)), self::LOOKUP) as $ids) {
            foreach (Conversation::query()->open()->whereIn('contact_id', $ids)->distinct()->pluck('contact_id') as $contactId) {
                $withOpenConversation[(int) $contactId] = true;
            }
        }

        $decisions = $later = [];
        /** @var array<int, true> $taken */
        $taken = [];

        // Pass A: clients whose mark is already on a real contact out of the trash.
        foreach ($rows as $row) {
            $holder = $holders[$row->id] ?? null;

            if ($holder === null) {
                $later[] = $row;

                continue;
            }

            $taken[$holder->id] = true;
            $phone = (string) $row->phone;
            $extra = [];
            $changePhone = false;

            if ($phone === $holder->phone) {
                // A note that did not fit leaves the phone matching: that pendency stays for "Tentar de novo".
                $extra = $holder->laratransfer_phone_issue === LaraTransferPhoneIssue::NoteNotSaved
                    ? ['laratransfer_phone_conflict_contact_id' => null]
                    : self::PHONE_STATE_CLEARED;
            } elseif (($otherNumbers[$phone] ?? null) === $holder->id || $holder->hasLaraTransferPhonePending()) {
                $report->phoneDiffers++;
            } elseif (isset($byPhone[$phone])) {
                $other = $byPhone[$phone];
                $extra = ['laratransfer_phone_conflict_contact_id' => $other->is_simulation || $other->trashed() ? null : $other->id];
                $report->possibleDuplicates++;
            } elseif (isset($withOpenConversation[$holder->id])) {
                $report->phoneChangesWaiting++;
            } else {
                $extra = ['laratransfer_phone_conflict_contact_id' => null];
                $changePhone = true;
                $report->phonesChanged++;
            }

            $decisions[] = ['row' => $row, 'contactId' => $holder->id, 'extra' => $extra, 'changePhone' => $changePhone];
        }

        // Pass B: the other clients, by primary phone, then by another number, else a new contact.
        foreach ($later as $row) {
            $phone = (string) $row->phone;
            $contact = $byPhone[$phone] ?? null;

            if ($contact !== null && $contact->is_simulation) {
                $report->invalidPhone++;

                continue;
            }

            $contactId = $contact->id ?? $otherNumbers[$phone] ?? null;

            if ($contactId !== null) {
                if (isset($taken[$contactId])) {
                    $report->sameContact++;

                    continue;
                }

                $taken[$contactId] = true;
            }

            $decisions[] = ['row' => $row, 'contactId' => $contactId, 'extra' => [], 'changePhone' => false];
        }

        return $decisions;
    }

    /**
     * @param  list<Decision>  $decisions
     */
    private function writeChunk(array $decisions, LaraTransferSyncReport $report, CarbonImmutable $now): void
    {
        // One instance per contact, so a contact that loses an id and gets another in the same chunk
        // is saved from a single, up-to-date model.
        /** @var array<int, Contact> $pool */
        $pool = [];

        Contact::withTrashed()
            ->whereIn('id', array_filter(array_map(fn (array $decision): ?int => $decision['contactId'], $decisions)))
            ->lockForUpdate()
            ->get()
            ->each(function (Contact $contact) use (&$pool): void {
                $pool[$contact->id] = $contact;
            });

        Contact::withTrashed()
            ->whereIn('laratransfer_client_id', array_map(fn (array $decision): int => $decision['row']->id, $decisions))
            ->whereNotIn('id', array_keys($pool))
            ->get()
            ->each(function (Contact $holder) use (&$pool): void {
                $pool[$holder->id] = $holder;
            });

        foreach ($decisions as $decision) {
            $row = $decision['row'];
            $contact = $decision['contactId'] === null ? null : $pool[$decision['contactId']];

            foreach ($pool as $holder) {
                if ($holder->laratransfer_client_id !== null && (int) $holder->laratransfer_client_id === $row->id && $holder->id !== $contact?->id) {
                    $holder->forceFill(self::CLEARED)->save();
                }
            }

            $mark = [
                'laratransfer_client_id' => $row->id,
                'laratransfer_transfers' => $row->transfers,
                'laratransfer_client_type' => $row->type,
                'laratransfer_synced_at' => $now,
                ...$decision['extra'],
            ];

            if ($contact === null) {
                $contact = $this->create($row, $mark);
                $pool[$contact->id] = $contact;
                $report->created++;
            } else {
                if ($decision['changePhone']) {
                    // Only for a contact without an open conversation: no event, no push, no notice.
                    ContactPhones::changePrimary($contact, (string) $row->phone, ContactPhoneKind::Previous, null);
                }

                $this->mark($contact, $row, $mark);
                $report->marked++;
            }

            if (! $contact->trashed()) {
                $this->addEmail($contact, $row->email, $report);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $mark
     */
    private function create(LaraTransferClientRow $row, array $mark): Contact
    {
        $phone = (string) $row->phone;
        $name = trim($row->name);

        $contact = new Contact([
            'name' => Str::limit($name === '' ? (PhoneNormalizer::format($phone) ?? $phone) : $name, 150, ''),
            'phone' => $phone,
            'is_simulation' => false,
            'source' => ContactSource::LaraTransfer,
            'email' => null,
            'city' => $this->city($row->city),
        ]);

        // The phone mutator gave the UF of the area code; the LaraTransfer one only fills a gap.
        if ($contact->uf === null) {
            $contact->uf = BrazilianStates::fromText($row->state);
        }

        $contact->forceFill($mark)->save();

        return $contact;
    }

    /**
     * Name never changes; UF and city only fill empty fields; a trashed contact gets only the mark.
     *
     * @param  array<string, mixed>  $mark
     */
    private function mark(Contact $contact, LaraTransferClientRow $row, array $mark): void
    {
        if (! $contact->trashed()) {
            if ($contact->uf === null && ! $contact->uf_is_manual) {
                $contact->uf = BrazilianStates::fromText($row->state);
            }

            $city = $this->city($row->city);

            if ($city !== null && trim((string) $contact->city) === '') {
                $contact->city = $city;
            }
        }

        $contact->forceFill($mark)->save();
    }

    private function addEmail(Contact $contact, ?string $raw, LaraTransferSyncReport $report): void
    {
        if ($raw === null) {
            return;
        }

        $email = ContactEmails::normalize($raw);

        if ($email === '' || mb_strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false || EmailExtractor::isIgnored($email)) {
            return;
        }

        // Already in the list, active or removed: a removed address stays removed.
        if (ContactEmail::where('contact_id', $contact->id)->where('email', $email)->exists()) {
            return;
        }

        $elsewhere = ContactEmail::active()
            ->where('email', $email)
            ->where('contact_id', '!=', $contact->id)
            ->whereHas('contact', fn (Builder $query) => $query->where('is_simulation', false)->whereNull('deleted_at'))
            ->exists();

        if ($elsewhere) {
            // No alert: a sync would ring the bell hundreds of times at once.
            $report->emailsOnOtherContact++;

            return;
        }

        $row = ContactEmail::create([
            'contact_id' => $contact->id,
            'email' => $email,
            'source' => ContactEmailSource::LaraTransfer,
        ]);

        // Becomes the primary one only when the contact has none (saved quietly: no second list row).
        ContactEmails::adopt($row);
        $report->emailsAdded++;
    }

    /**
     * Contacts still marked with an id that did not come in this full run lose the mark.
     *
     * @param  list<int>  $clientIds
     */
    private function unmarkMissing(array $clientIds, LaraTransferSyncReport $report): void
    {
        $present = array_flip($clientIds);

        $stale = Contact::withTrashed()
            ->client()
            ->pluck('laratransfer_client_id', 'id')
            ->reject(fn (mixed $clientId): bool => isset($present[(int) $clientId]))
            ->keys()
            ->all();

        foreach (array_chunk($stale, self::CHUNK) as $ids) {
            DB::transaction(fn () => Contact::withTrashed()
                ->whereIn('id', $ids)
                ->update([...self::CLEARED, 'updated_at' => CarbonImmutable::now()]));
        }

        $report->unmarked = count($stale);
    }

    private function city(?string $city): ?string
    {
        $city = trim((string) $city);

        return $city === '' ? null : Str::limit($city, 120, '');
    }
}
