<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Models\Scopes\NotSimulated;
use Carbon\CarbonImmutable;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int $conversation_id
 * @property MessageType $type
 * @property MessageKind $kind
 * @property int|null $user_id
 * @property string|null $sender_name
 * @property string $body
 * @property string|null $wamid
 * @property string|null $media_path
 * @property string|null $media_mime
 * @property array<string, mixed>|null $meta
 * @property DeliveryStatus|null $delivery_status where a message the product sends over WhatsApp (of the team or of the AI) is; null otherwise
 * @property string|null $delivery_error why the delivery failed, in Portuguese
 * @property int|null $whatsapp_number_id number a message of the client arrived by; null for everything else
 * @property int|null $reply_to_message_id message this one quotes; null when it quotes none
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Conversation $conversation
 * @property-read User|null $author
 * @property-read WhatsappNumber|null $whatsappNumber
 * @property-read Message|null $replyTo
 */
#[Fillable(['conversation_id', 'type', 'kind', 'user_id', 'sender_name', 'body', 'wamid', 'media_path', 'media_mime', 'meta', 'delivery_status', 'delivery_error', 'whatsapp_number_id', 'reply_to_message_id'])]
class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    public const string TRANSCRIPTION_PENDING = 'pending';

    public const string TRANSCRIPTION_DONE = 'done';

    public const string TRANSCRIPTION_FAILED = 'failed';

    public const string TRANSCRIPTION_NO_SPEECH = 'no_speech';

    public const string NOTE_TEAM = 'team';

    public const string NOTE_TRANSFER = 'transfer';

    public const string NOTE_EMAIL_ALERT = 'email_alert';

    public const string NOTE_PHONE_ALERT = 'phone_alert';

    public const int DELIVERY_STUCK_MINUTES = 5;

    public const string MEDIA_DISK = 's3';

    /**
     * The folder of the media disk every message file lives under (`whatsapp/<conversation>/<file>`).
     */
    public const string MEDIA_DIRECTORY = 'whatsapp';

    public const int MEDIA_URL_MINUTES = 15;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => MessageType::class,
            'kind' => MessageKind::class,
            'meta' => 'array',
            'delivery_status' => DeliveryStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class)->withoutGlobalScope(NotSimulated::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<WhatsappNumber, $this>
     */
    public function whatsappNumber(): BelongsTo
    {
        return $this->belongsTo(WhatsappNumber::class);
    }

    /**
     * The message this one replies to.
     *
     * @return BelongsTo<Message, $this>
     */
    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_message_id');
    }

    /**
     * Whether a reply can quote this message: the only definition of "can be quoted".
     */
    public function isQuotable(): bool
    {
        return in_array($this->type, [MessageType::Inbound, MessageType::Outbound, MessageType::Ai], true)
            && $this->wamid !== null;
    }

    /**
     * Still "sending" long after it was queued: the job was lost or no worker serves the
     * queue. The attendant may send it again.
     */
    public function isDeliveryStuck(): bool
    {
        return $this->delivery_status === DeliveryStatus::Pending
            && $this->updated_at !== null
            && $this->updated_at->lt(now()->subMinutes(self::DELIVERY_STUCK_MINUTES));
    }

    public function isDeliveryFailed(): bool
    {
        return $this->delivery_status === DeliveryStatus::Failed;
    }

    /**
     * A note written by a person, marked in `meta` so it stays one when the author is deleted.
     */
    public function isTeamNote(): bool
    {
        return $this->type === MessageType::Note
            && in_array($this->meta['note'] ?? null, [self::NOTE_TEAM, self::NOTE_TRANSFER], true);
    }

    /**
     * The red alert the system writes when the harvest finds an email to double-check.
     */
    public function isEmailAlertNote(): bool
    {
        return $this->type === MessageType::Note && ($this->meta['note'] ?? null) === self::NOTE_EMAIL_ALERT;
    }

    /**
     * The red alert the system writes when a message comes from a number registered on another contact.
     */
    public function isPhoneAlertNote(): bool
    {
        return $this->type === MessageType::Note && ($this->meta['note'] ?? null) === self::NOTE_PHONE_ALERT;
    }

    /**
     * Any red alert of the system (email or phone): never shown to the AI nor taken as the summary.
     */
    public function isAlertNote(): bool
    {
        return $this->isEmailAlertNote() || $this->isPhoneAlertNote();
    }

    public function isTransferNote(): bool
    {
        return $this->type === MessageType::Note && ($this->meta['note'] ?? null) === self::NOTE_TRANSFER;
    }

    /**
     * A team note written while the AI attended the conversation: guidance the AI reads.
     */
    public function isAiGuidance(): bool
    {
        return $this->type === MessageType::Note
            && ($this->meta['note'] ?? null) === self::NOTE_TEAM
            && ($this->meta['for_ai'] ?? null) === true;
    }

    /**
     * How a note is drawn:'team', 'transfer', 'email_alert', 'phone_alert' or 'ai'; null when the message is not a note.
     */
    public function noteLook(): ?string
    {
        if ($this->type !== MessageType::Note) {
            return null;
        }

        return match (true) {
            $this->isTransferNote() => self::NOTE_TRANSFER,
            $this->isEmailAlertNote() => self::NOTE_EMAIL_ALERT,
            $this->isPhoneAlertNote() => self::NOTE_PHONE_ALERT,
            $this->isTeamNote() => self::NOTE_TEAM,
            default => 'ai',
        };
    }

    public function hasMedia(): bool
    {
        return $this->media_path !== null;
    }

    /**
     * Whether a path is a message file: inside MEDIA_DIRECTORY, without climbing out. A path that is not
     * (forged with `..`, or carrying the root of another company) is never handed out as an address.
     */
    public static function isMediaPath(string $path): bool
    {
        return str_starts_with($path, self::MEDIA_DIRECTORY.'/')
            && ! in_array('..', explode('/', str_replace('\\', '/', $path)), strict: true);
    }

    /**
     * Meta's media id, kept in `meta` so the n8n can download the file for the AI.
     */
    public function mediaId(): ?string
    {
        $id = $this->meta['media_id'] ?? null;

        return is_string($id) && $id !== '' ? $id : null;
    }

    public function transcriptionStatus(): ?string
    {
        $status = $this->meta['transcription'] ?? null;

        return is_string($status) ? $status : null;
    }

    public function isTranscribing(): bool
    {
        return $this->kind === MessageKind::Audio && $this->transcriptionStatus() === self::TRANSCRIPTION_PENDING;
    }

    /**
     * Short-lived URL of the stored media, or null before the download finishes.
     */
    public function mediaUrl(): ?string
    {
        if ($this->media_path === null) {
            return null;
        }

        return Storage::disk(self::MEDIA_DISK)->temporaryUrl($this->media_path, now()->addMinutes(self::MEDIA_URL_MINUTES));
    }
}
