<?php

namespace App\Support;

/**
 * Numbers of one run of the LaraTransfer clients sync (the same for a dry run).
 */
final class LaraTransferSyncReport
{
    /** Rows read from LaraTransfer, all pages. */
    public int $read = 0;

    /** Existing contacts (trash included) that got the client mark. */
    public int $marked = 0;

    /** Contacts created for clients that had none here. */
    public int $created = 0;

    public int $emailsAdded = 0;

    /** Emails not written because they are active on another contact. */
    public int $emailsOnOtherContact = 0;

    public int $invalidPhone = 0;

    /** Clients dropped because another client has the same canonical phone. */
    public int $duplicatePhone = 0;

    /** Contacts that lost the client mark (not in this run). */
    public int $unmarked = 0;

    /** Clients not linked because their contact already got another client in this run (rule 1 wins). */
    public int $sameContact = 0;

    /** Clients kept on their contact although LaraTransfer has another phone (an other number, or a pending correction from here). */
    public int $phoneDiffers = 0;

    /** Contacts whose primary phone followed the change made at LaraTransfer. */
    public int $phonesChanged = 0;

    /** Phone changes waiting for the contact's open conversation to close. */
    public int $phoneChangesWaiting = 0;

    /** Clients whose new phone is the primary phone of another contact: the team decides whether to merge. */
    public int $possibleDuplicates = 0;

    /**
     * @return array<string, int>
     */
    public function toArray(): array
    {
        return [
            'read' => $this->read,
            'marked' => $this->marked,
            'created' => $this->created,
            'emailsAdded' => $this->emailsAdded,
            'emailsOnOtherContact' => $this->emailsOnOtherContact,
            'invalidPhone' => $this->invalidPhone,
            'duplicatePhone' => $this->duplicatePhone,
            'unmarked' => $this->unmarked,
            'sameContact' => $this->sameContact,
            'phoneDiffers' => $this->phoneDiffers,
            'phonesChanged' => $this->phonesChanged,
            'phoneChangesWaiting' => $this->phoneChangesWaiting,
            'possibleDuplicates' => $this->possibleDuplicates,
        ];
    }
}
