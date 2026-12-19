<?php

namespace App\Models;

use App\Enums\ContactEmailAlert;
use App\Enums\ContactEmailSource;
use Carbon\CarbonImmutable;
use Database\Factories\ContactEmailFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An email address of a contact. A contact may have several; `contacts.email` is the primary one.
 *
 * @property int $id
 * @property int $contact_id
 * @property string $email always lowercase, no surrounding spaces
 * @property ContactEmailSource $source
 * @property int|null $message_id message where the email was found (source conversation only)
 * @property CarbonImmutable|null $removed_at removed by the team; the harvest never writes it again
 * @property int|null $removed_by_user_id
 * @property ContactEmailAlert|null $alert
 * @property int|null $alert_conversation_id conversation where the alert was given
 * @property CarbonImmutable|null $reviewed_at
 * @property int|null $reviewed_by_user_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Contact $contact
 * @property-read Message|null $message
 * @property-read Conversation|null $alertConversation
 */
#[Fillable([
    'contact_id', 'email', 'source', 'message_id', 'removed_at', 'removed_by_user_id',
    'alert', 'alert_conversation_id', 'reviewed_at', 'reviewed_by_user_id',
])]
class ContactEmail extends Model
{
    /** @use HasFactory<ContactEmailFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => ContactEmailSource::class,
            'alert' => ContactEmailAlert::class,
            'removed_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Message, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function alertConversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'alert_conversation_id');
    }

    /**
     * Usable addresses: not removed, and not a suspected typo nobody has confirmed yet.
     *
     * @param  Builder<ContactEmail>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNull('removed_at')
            ->where(function (Builder $query): void {
                $query->whereNull('alert')
                    ->orWhere('alert', '!=', ContactEmailAlert::SuspectedTypo->value)
                    ->orWhereNotNull('reviewed_at');
            });
    }

    /**
     * Alerts still waiting for someone, raised in a conversation (the ones that ring the bell).
     *
     * @param  Builder<ContactEmail>  $query
     */
    #[Scope]
    protected function pendingAlert(Builder $query): void
    {
        $query->whereNotNull('alert')
            ->whereNull('reviewed_at')
            ->whereNull('removed_at')
            ->whereNotNull('alert_conversation_id');
    }

    public function isActive(): bool
    {
        return $this->removed_at === null
            && ! ($this->alert === ContactEmailAlert::SuspectedTypo && $this->reviewed_at === null);
    }
}
