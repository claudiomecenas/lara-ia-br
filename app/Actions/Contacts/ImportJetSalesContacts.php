<?php

namespace App\Actions\Contacts;

use App\Enums\ContactSource;
use App\Models\Contact;
use App\Support\JetSales\ImportReport;
use App\Support\JetSales\JetSalesContactRow;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Imports the JetSales contacts export: one contact per canonical phone, existing contacts
 * enriched instead of duplicated, and a second run only merges the JetSales rows by id.
 * Nothing here is broadcast: contacts are not observed and no conversation is touched.
 */
class ImportJetSalesContacts
{
    private const int BATCH = 500;

    /**
     * @param  iterable<array<string, string|null>>  $rows  raw spreadsheet rows (column => text)
     */
    public function handle(iterable $rows, bool $dryRun = false): ImportReport
    {
        $report = new ImportReport;

        $units = $this->resolve($this->group($rows, $report), $report);

        foreach (array_chunk($units, self::BATCH) as $batch) {
            if ($dryRun) {
                $this->importBatch($batch, $report, write: false);

                continue;
            }

            DB::transaction(fn () => $this->importBatch($batch, $report, write: true));
        }

        return $report;
    }

    /**
     * Accepted rows grouped by canonical phone, each group sorted oldest first
     * (smallest createdAt, rows without date last, then smallest id).
     *
     * @param  iterable<array<string, string|null>>  $rows
     * @return array<string, list<JetSalesContactRow>>
     */
    private function group(iterable $rows, ImportReport $report): array
    {
        $groups = [];
        $seenIds = [];

        foreach ($rows as $raw) {
            $report->read++;
            $row = JetSalesContactRow::from($raw);
            $number = $this->number($row);

            if (preg_match('/^\d+$/', trim((string) ($raw['id'] ?? ''))) !== 1 || $row->jetsalesId <= 0) {
                $report->skip('invalid_id', $number);

                continue;
            }

            if ($row->skipReason !== null || $row->phone === null) {
                $report->skip($row->skipReason ?? 'invalid_phone', $number);

                continue;
            }

            if (isset($seenIds[$row->jetsalesId])) {
                $report->skip('duplicate_id', $number);

                continue;
            }

            $seenIds[$row->jetsalesId] = true;
            $groups[$row->phone][] = $row;
        }

        foreach ($groups as $phone => $group) {
            $groups[$phone] = $this->sortOldestFirst($group);
        }

        return $groups;
    }

    /**
     * Finds the existing contact of each group (by any of its JetSales ids, then by phone)
     * and joins groups that land on the same contact, so each contact is handled once.
     *
     * @param  array<string, list<JetSalesContactRow>>  $groups
     * @return list<array{phone: string, contactId: int|null, rows: list<JetSalesContactRow>}>
     */
    private function resolve(array $groups, ImportReport $report): array
    {
        $knownIds = $this->knownJetSalesIds();
        $units = [];

        foreach (array_chunk($groups, self::BATCH, true) as $chunk) {
            $byPhone = Contact::query()->withTrashed()
                ->whereIn('phone', array_map('strval', array_keys($chunk)))
                ->get(['id', 'phone', 'is_simulation'])
                ->keyBy('phone');

            foreach ($chunk as $phone => $rows) {
                $phone = (string) $phone;
                $contactId = null;

                foreach ($rows as $row) {
                    if (isset($knownIds[$row->jetsalesId])) {
                        $contactId = $knownIds[$row->jetsalesId];

                        break;
                    }
                }

                if ($contactId === null && ($existing = $byPhone->get($phone)) !== null) {
                    if ($existing->is_simulation) {
                        $this->skipRows('simulation_phone', $rows, $report);

                        continue;
                    }

                    $contactId = $existing->id;
                }

                $key = $contactId === null ? "phone:{$phone}" : "contact:{$contactId}";

                if (isset($units[$key])) {
                    $units[$key]['rows'] = $this->sortOldestFirst([...$units[$key]['rows'], ...$rows]);
                } else {
                    $units[$key] = ['phone' => $phone, 'contactId' => $contactId, 'rows' => $rows];
                }
            }
        }

        return array_values($units);
    }

    /**
     * @param  list<array{phone: string, contactId: int|null, rows: list<JetSalesContactRow>}>  $batch
     */
    private function importBatch(array $batch, ImportReport $report, bool $write): void
    {
        $ids = array_values(array_filter(array_column($batch, 'contactId')));
        $newPhones = array_column(array_filter($batch, fn (array $unit): bool => $unit['contactId'] === null), 'phone');

        $query = Contact::query()->withTrashed()
            ->where(fn ($query) => $query->whereIn('id', $ids)->orWhereIn('phone', $newPhones));

        if ($write) {
            $query->lockForUpdate();
        }

        /** @var Collection<int, Contact> $contacts */
        $contacts = $query->get();
        $byId = $contacts->keyBy('id');
        $byPhone = $contacts->keyBy('phone');

        foreach ($batch as $unit) {
            // A contact may have appeared by phone since resolve() (a lead writing in meanwhile).
            $contact = $unit['contactId'] !== null ? $byId->get($unit['contactId']) : $byPhone->get($unit['phone']);

            if ($contact?->is_simulation) {
                $this->skipRows('simulation_phone', $unit['rows'], $report);

                continue;
            }

            foreach ($unit['rows'] as $row) {
                $report->withoutDate += $row->createdAt === null ? 1 : 0;
                if ($row->createdAt !== null) {
                    $report->noteDate($row->createdAt);
                }
                $report->emailsDiscarded += $row->emailDiscarded ? 1 : 0;
            }

            $contact === null
                ? $this->create($unit['phone'], $unit['rows'], $report, $write)
                : $this->update($contact, $unit['rows'], $report, $write);
        }
    }

    /**
     * @param  list<JetSalesContactRow>  $rows
     */
    private function create(string $phone, array $rows, ImportReport $report, bool $write): void
    {
        $contact = new Contact;
        $contact->forceFill([
            'name' => $this->usefulName($rows) ?? $rows[0]->name,
            'phone' => $phone,
            'is_simulation' => false,
            'email' => $this->email($rows),
            'source' => ContactSource::JetSales,
            'jetsales_id' => $rows[0]->jetsalesId,
            'jetsales_data' => array_map(fn (JetSalesContactRow $row): array => $row->raw, $rows),
        ]);

        $createdAt = $this->oldestDate($rows);
        if ($createdAt !== null) {
            $contact->created_at = $createdAt;
        }

        if ($write) {
            $contact->save();
        }

        $report->created++;
    }

    /**
     * Rules 8 and 11 of the spec: a contact imported before only gets its JetSales rows merged;
     * a contact that came from elsewhere is enriched without losing what the team typed.
     *
     * @param  list<JetSalesContactRow>  $rows
     */
    private function update(Contact $contact, array $rows, ImportReport $report, bool $write): void
    {
        if ($contact->trashed()) {
            $report->trashed++;
        }

        $contact->jetsales_data = $this->mergeRows($contact->jetsales_data ?? [], $rows);

        if ($contact->jetsales_id !== null) {
            $report->alreadyImported++;
        } else {
            $contact->jetsales_id = $rows[0]->jetsalesId;
            $contact->source = ContactSource::JetSales;
            $contact->email ??= $this->email($rows);

            $createdAt = $this->oldestDate($rows);
            if ($createdAt !== null && ($contact->created_at === null || $createdAt->lt($contact->created_at))) {
                $contact->created_at = $createdAt;
            }

            $name = $this->usefulName($rows);
            if ($name !== null && $contact->hasPlaceholderName()) {
                $contact->name = $name;
            }

            $report->enriched++;
        }

        if ($write) {
            $contact->save();
        }
    }

    /**
     * Rows with an id already stored are replaced; new ids are appended; none is removed.
     *
     * @param  list<array<string, mixed>>  $stored
     * @param  list<JetSalesContactRow>  $rows
     * @return list<array<string, mixed>>
     */
    private function mergeRows(array $stored, array $rows): array
    {
        $merged = [];

        foreach ($stored as $storedRow) {
            $key = isset($storedRow['id']) && is_scalar($storedRow['id']) ? 'id:'.(int) $storedRow['id'] : 'row:'.count($merged);
            $merged[$key] = $storedRow;
        }

        foreach ($rows as $row) {
            $merged['id:'.$row->jetsalesId] = $row->raw;
        }

        return array_values($merged);
    }

    /**
     * JetSales id => contact id, from the jetsales_id column and from every row kept in jetsales_data.
     *
     * @return array<int, int>
     */
    private function knownJetSalesIds(): array
    {
        $map = [];

        foreach (DB::table('contacts')->where('is_simulation', false)->whereNotNull('jetsales_id')->select(['id', 'jetsales_id'])->cursor() as $contact) {
            $map[(int) $contact->jetsales_id] = (int) $contact->id;
        }

        $kept = DB::cursor(<<<'SQL'
            select contacts.id, element->>'id' as jetsales_id
            from contacts
            cross join lateral jsonb_array_elements(contacts.jetsales_data) as element
            where contacts.is_simulation = false
              and jsonb_typeof(contacts.jetsales_data) = 'array'
              and jsonb_typeof(element) = 'object'
            SQL);

        foreach ($kept as $contact) {
            $id = (int) $contact->jetsales_id;

            if ($id > 0) {
                $map[$id] ??= (int) $contact->id;
            }
        }

        return $map;
    }

    /**
     * @param  list<JetSalesContactRow>  $rows
     * @return list<JetSalesContactRow>
     */
    private function sortOldestFirst(array $rows): array
    {
        usort($rows, function (JetSalesContactRow $a, JetSalesContactRow $b): int {
            if ($a->createdAt === null || $b->createdAt === null) {
                $byDate = ($a->createdAt === null) <=> ($b->createdAt === null);
            } else {
                $byDate = $a->createdAt->getTimestamp() <=> $b->createdAt->getTimestamp();
            }

            return $byDate !== 0 ? $byDate : $a->jetsalesId <=> $b->jetsalesId;
        });

        return $rows;
    }

    /**
     * @param  list<JetSalesContactRow>  $rows
     */
    private function usefulName(array $rows): ?string
    {
        foreach ($rows as $row) {
            if ($row->nameIsUseful) {
                return $row->name;
            }
        }

        return null;
    }

    /**
     * @param  list<JetSalesContactRow>  $rows
     */
    private function email(array $rows): ?string
    {
        foreach ($rows as $row) {
            if ($row->email !== null) {
                return $row->email;
            }
        }

        return null;
    }

    /**
     * @param  list<JetSalesContactRow>  $rows
     */
    private function oldestDate(array $rows): ?CarbonImmutable
    {
        return $rows[0]->createdAt;
    }

    /**
     * @param  list<JetSalesContactRow>  $rows
     */
    private function skipRows(string $reason, array $rows, ImportReport $report): void
    {
        foreach ($rows as $row) {
            $report->skip($reason, $this->number($row));
        }
    }

    private function number(JetSalesContactRow $row): string
    {
        $number = trim((string) ($row->raw['number'] ?? ''));

        return $number === '' ? '(sem número)' : $number;
    }
}
