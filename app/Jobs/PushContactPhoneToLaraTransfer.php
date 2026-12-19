<?php

namespace App\Jobs;

use App\Enums\LaraTransferPhoneIssue;
use App\Models\Contact;
use App\Services\LaraTransfer\ClientPhoneUpdateStatus;
use App\Services\LaraTransfer\LaraTransferClient;
use App\Support\LaraTransferPhoneNotes;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Sends the contact's primary phone, with the other numbers as observation lines, to the client's
 * record at LaraTransfer. Running it twice sends the same request and leaves the same state.
 */
class PushContactPhoneToLaraTransfer implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public int $contactId)
    {
        $this->onQueue('default');
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(LaraTransferClient $client): void
    {
        $contact = Contact::query()->find($this->contactId);

        if ($contact === null || $contact->laratransfer_client_id === null) {
            return;
        }

        $notes = LaraTransferPhoneNotes::for($contact);

        // LaraTransferUnavailable is left to the queue, which retries it.
        $result = $client->updateClientPhone($contact->laratransfer_client_id, $contact->phone, $notes);

        match ($result->status) {
            ClientPhoneUpdateStatus::Updated => $result->noteSaved || $notes === []
                ? $this->record($contact, null, true)
                : $this->record($contact, LaraTransferPhoneIssue::NoteNotSaved, false),
            ClientPhoneUpdateStatus::PhoneTaken => $this->record($contact, LaraTransferPhoneIssue::PhoneTaken, false),
            ClientPhoneUpdateStatus::ClientMissing => $this->record($contact, LaraTransferPhoneIssue::ClientMissing, false),
        };
    }

    public function failed(?Throwable $exception): void
    {
        $contact = Contact::query()->find($this->contactId);

        if ($contact === null || $contact->laratransfer_client_id === null) {
            return;
        }

        // An earlier job's success may have cleared the date this dispatch set: without it there is no
        // strip and "Tentar de novo" refuses for lack of pendency.
        $contact->forceFill([
            'laratransfer_phone_issue' => LaraTransferPhoneIssue::Unavailable,
            'laratransfer_phone_pending_at' => $contact->laratransfer_phone_pending_at ?? now(),
        ])->save();
    }

    private function record(Contact $contact, ?LaraTransferPhoneIssue $issue, bool $clearPending): void
    {
        $values = ['laratransfer_phone_issue' => $issue];

        if ($clearPending) {
            $values['laratransfer_phone_pending_at'] = null;
        }

        $contact->forceFill($values)->save();
    }
}
