<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use App\Enums\MessageType;
use App\Models\Scopes\NotLegacy;
use App\Models\Scopes\NotSimulated;
use App\Observers\ConversationObserver;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Database\Factories\ConversationFactory;
use Filament\Support\Colors\Color;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $contact_id
 * @property int|null $stage_id null only on a closed conversation whose stage was deleted
 * @property int|null $assigned_user_id
 * @property int $position
 * @property string|null $last_message_preview
 * @property CarbonImmutable|null $last_message_at
 * @property int $unread_count
 * @property CarbonImmutable $opened_at
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable|null $handed_off_at
 * @property int|null $closing_reason_id
 * @property string|null $summary
 * @property int|null $closed_by_user_id
 * @property bool $closed_by_ai
 * @property CarbonImmutable|null $ai_closure_reviewed_at
 * @property array<string, mixed>|null $contact_context
 * @property bool $is_simulation
 * @property int|null $whatsapp_number_id number the client last wrote to; null = goes out by the default number
 * @property CarbonImmutable|null $last_inbound_at last message of the client: base of the 24h WhatsApp window
 * @property CarbonImmutable|null $awaiting_reply_since since when the client waits for a reply of the team; null when nobody waits
 * @property CarbonImmutable|null $pinned_at since when the card is pinned on top of its board column, for the whole team
 * @property int|null $pinned_by_user_id who pinned it: the only one who unpins
 * @property CarbonImmutable|null $ai_reply_failed_at when bela:watch-replies found the lead waiting too long for the Bela; null = no failure to warn about
 * @property CarbonImmutable|null $ai_reply_requested_at last time the team asked the Bela to answer
 * @property bool $is_legacy imported from the JetSales, hidden by the global scope `NotLegacy`
 * @property int|null $jetsales_ticket_id
 * @property string|null $jetsales_status open, pending or closed, as in the last imported backup
 * @property array<string, mixed>|null $jetsales_data original ticket row
 * @property string|null $legacy_kept_reason why an open JetSales ticket stayed in the legacy at the cutover, for good
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Contact $contact
 * @property-read Stage|null $stage
 * @property-read WhatsappNumber|null $whatsappNumber
 * @property-read User|null $assignee
 * @property-read User|null $pinnedBy
 * @property-read ClosingReason|null $closingReason
 * @property-read User|null $closedBy
 * @property-read Collection<int, Message> $messages
 * @property-read Simulation|null $simulation
 * @property-read Collection<int, Conversation> $contactConversations
 * @property-read int|null $contact_conversations_count
 * @property-read int|null $closed_conversations_count closed conversations of the contact; loaded only by the Fechados tab
 */
#[ObservedBy(ConversationObserver::class)]
#[ScopedBy([NotSimulated::class, NotLegacy::class])]
#[Fillable([
    'contact_id',
    'stage_id',
    'assigned_user_id',
    'position',
    'last_message_preview',
    'last_message_at',
    'unread_count',
    'opened_at',
    'closed_at',
    'closing_reason_id',
    'summary',
    'closed_by_user_id',
    'handed_off_at',
    'closed_by_ai',
    'ai_closure_reviewed_at',
    'contact_context',
    'is_simulation',
    'is_legacy',
    'jetsales_ticket_id',
    'jetsales_status',
    'jetsales_data',
    'whatsapp_number_id',
    'last_inbound_at',
    'awaiting_reply_since',
])]
class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use HasFactory;

    public const int WHATSAPP_WINDOW_HOURS = 24;

    public const string NO_STAGE_LABEL = 'Sem etapa';

    /** @var array<string, mixed> */
    protected $attributes = [
        'closed_by_ai' => false,
        'is_simulation' => false,
        'is_legacy' => false,
        'pinned_at' => null,
        'pinned_by_user_id' => null,
    ];

    protected static function booted(): void
    {
        static::creating(function (Conversation $conversation): void {
            if ($conversation->getAttribute('opened_at') === null) {
                $conversation->opened_at = now()->toImmutable();
            }

            if ($conversation->getAttribute('position') === null) {
                $stageQuery = static::query()->where('stage_id', $conversation->stage_id);
                $conversation->position = $stageQuery->exists() ? (int) $stageQuery->max('position') + 1 : 0;
            }
        });

        // The hand-off mark lasts until someone takes the conversation or it closes,
        // whichever path made the change (Action or Filament form).
        static::saving(function (Conversation $conversation): void {
            $attributes = $conversation->getAttributes();

            if (($attributes['handed_off_at'] ?? null) !== null
                && (($attributes['assigned_user_id'] ?? null) !== null || ($attributes['closed_at'] ?? null) !== null)) {
                $conversation->handed_off_at = null;
            }

            // A closed conversation leaves the board, so its pin goes too, whichever path closed it.
            if (($attributes['closed_at'] ?? null) !== null && ($attributes['pinned_at'] ?? null) !== null) {
                $conversation->pinned_at = null;
                $conversation->pinned_by_user_id = null;
            }

            // "The Bela did not answer" lasts while the lead still waits for the Bela, whichever path ended it.
            if (($attributes['ai_reply_failed_at'] ?? null) !== null && ! $conversation->stillWaitsForAi()) {
                $conversation->ai_reply_failed_at = null;
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'unread_count' => 'integer',
            'last_message_at' => 'immutable_datetime',
            'opened_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'handed_off_at' => 'immutable_datetime',
            'closed_by_ai' => 'boolean',
            'ai_closure_reviewed_at' => 'immutable_datetime',
            'contact_context' => 'array',
            'is_simulation' => 'boolean',
            'is_legacy' => 'boolean',
            'last_inbound_at' => 'immutable_datetime',
            'awaiting_reply_since' => 'immutable_datetime',
            'pinned_at' => 'immutable_datetime',
            'ai_reply_failed_at' => 'immutable_datetime',
            'ai_reply_requested_at' => 'immutable_datetime',
            'jetsales_ticket_id' => 'integer',
            'jetsales_data' => 'array',
        ];
    }

    /**
     * Query including the conversations created by the Bela simulator, which the
     * global scope `NotSimulated` hides everywhere else.
     *
     * @return Builder<Conversation>
     */
    public static function withSimulations(): Builder
    {
        return Conversation::query()->withoutGlobalScope(NotSimulated::class);
    }

    /**
     * Query including the conversations imported from the JetSales, which the global scope
     * `NotLegacy` hides everywhere else. Simulations stay hidden.
     *
     * @return Builder<Conversation>
     */
    public static function withLegacy(): Builder
    {
        return Conversation::query()->withoutGlobalScope(NotLegacy::class);
    }

    /**
     * Only the conversations imported from the JetSales.
     *
     * @return Builder<Conversation>
     */
    public static function legacyOnly(): Builder
    {
        return static::withLegacy()->where('is_legacy', true);
    }

    /**
     * @return HasOne<Simulation, $this>
     */
    public function simulation(): HasOne
    {
        return $this->hasOne(Simulation::class);
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    /**
     * @return BelongsTo<WhatsappNumber, $this>
     */
    public function whatsappNumber(): BelongsTo
    {
        return $this->belongsTo(WhatsappNumber::class);
    }

    /**
     * The number the replies of this conversation go out by: its own while active, otherwise
     * the default one. Null when no active number is registered.
     */
    public function sendingNumber(): ?WhatsappNumber
    {
        $own = $this->whatsapp_number_id === null ? null : $this->whatsappNumber;

        return $own !== null && $own->is_active ? $own : WhatsappNumber::default();
    }

    /**
     * Loads the delivery status of the last message of the team, so the cards can flag a failed one.
     *
     * @param  Builder<Conversation>  $query
     */
    #[Scope]
    protected function withLastDelivery(Builder $query): void
    {
        $query->addSelect(['last_outbound_delivery' => Message::query()
            ->select('delivery_status')
            ->whereColumn('messages.conversation_id', 'conversations.id')
            ->where('type', MessageType::Outbound)
            // By id alone: it follows the sending order and uses the (conversation_id, id) index.
            ->orderByDesc('id')
            ->limit(1)]);
    }

    /**
     * Whether the last message of the team failed to go out. Only known on lists loaded with
     * `withLastDelivery()`; false elsewhere.
     */
    public function lastDeliveryFailed(): bool
    {
        return ($this->getAttributes()['last_outbound_delivery'] ?? null) === DeliveryStatus::Failed->value;
    }

    /**
     * Meta only accepts free text up to 24 hours after the last message of the client.
     */
    public function whatsappWindowOpen(): bool
    {
        $endsAt = $this->whatsappWindowEndsAt();

        return $endsAt !== null && $endsAt->isFuture();
    }

    public function whatsappWindowEndsAt(): ?CarbonImmutable
    {
        return $this->last_inbound_at?->addHours(self::WHATSAPP_WINDOW_HOURS);
    }

    /**
     * When the contact last wrote to a company number, in any conversation of theirs: Meta
     * counts the 24 hour window per contact and number. Messages before the contact's `inbound_cutoff_at` (a phone change) do not count. Null when no such message is known
     * (messages received before the number was recorded on them have none).
     */
    public function lastInboundAtOn(WhatsappNumber $number): ?CarbonImmutable
    {
        $at = $this->inboundOfContact()->where('whatsapp_number_id', $number->id)->max('created_at');

        return $at === null ? null : CarbonImmutable::parse($at);
    }

    /**
     * `lastInboundAtOn()` for every number the contact wrote to, in one query.
     *
     * @return array<int, CarbonImmutable> number id => last message of the contact by it
     */
    public function lastInboundAtByNumber(): array
    {
        return $this->inboundOfContact()
            ->whereNotNull('whatsapp_number_id')
            ->groupBy('whatsapp_number_id')
            ->selectRaw('whatsapp_number_id, max(created_at) as last_at')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->whatsapp_number_id => CarbonImmutable::parse($row->last_at)])
            ->all();
    }

    /**
     * @return Builder<Message>
     */
    private function inboundOfContact(): Builder
    {
        $cutoff = Contact::query()->withoutGlobalScopes()->whereKey($this->contact_id)->value('inbound_cutoff_at');

        return Message::query()
            ->where('type', MessageType::Inbound)
            ->when($cutoff !== null, fn (Builder $query) => $query->where('created_at', '>=', $cutoff))
            ->whereIn('conversation_id', self::query()->withoutGlobalScopes()->select('id')->where('contact_id', $this->contact_id));
    }

    /**
     * @return BelongsTo<Stage, $this>
     */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function pinnedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pinned_by_user_id');
    }

    /**
     * @return BelongsTo<ClosingReason, $this>
     */
    public function closingReason(): BelongsTo
    {
        return $this->belongsTo(ClosingReason::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_user_id');
    }

    /**
     * Every conversation of the same contact, this one and the JetSales legacy included. Load its count on lists
     * (`withCount('contactConversations')`) so cards can tell a new lead from a returning contact.
     *
     * @return HasMany<Conversation, $this>
     */
    public function contactConversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'contact_id', 'contact_id')->withoutGlobalScope(NotLegacy::class);
    }

    /**
     * How many conversations the contact had before this one. Uses the loaded count when present.
     */
    public function previousConversationsCount(): int
    {
        if ($this->contact_conversations_count !== null) {
            return max(0, $this->contact_conversations_count - 1);
        }

        return static::previousOf($this)->count();
    }

    public function isReturning(): bool
    {
        return $this->previousConversationsCount() > 0;
    }

    /**
     * @param  Builder<Conversation>  $query
     */
    #[Scope]
    protected function forContact(Builder $query, Contact $contact): void
    {
        $query->where('contact_id', $contact->id);
    }

    /**
     * Earlier conversations of the same contact, newest first. The chain has no pointer:
     * it is the contact plus the opening date and time. The JetSales legacy is an archive:
     * every legacy conversation of the contact is in the chain, whatever its date.
     *
     * @return Builder<Conversation>
     */
    public static function previousOf(Conversation $conversation): Builder
    {
        return static::withLegacy()
            ->where('contact_id', $conversation->contact_id)
            ->whereKeyNot($conversation->id)
            ->where(fn (Builder $chain) => $chain
                ->where('is_legacy', true)
                ->orWhere(fn (Builder $earlier) => $earlier
                    ->where('opened_at', '<=', $conversation->opened_at)
                    ->where(fn (Builder $query) => $query
                        ->where('opened_at', '<', $conversation->opened_at)
                        ->orWhere('id', '<', $conversation->id))))
            ->orderByDesc('opened_at')
            ->orderByDesc('id');
    }

    /**
     * Closed conversations of the real contact a client simulation plays, newest first.
     * The simulated contact is synthetic, so the chain comes from `simulations.phone`;
     * without a phone or a real contact with it, nothing.
     *
     * @return Builder<Conversation>
     */
    public static function realPreviousOf(Conversation $simulated): Builder
    {
        $simulated->loadMissing('simulation');
        $phone = $simulated->simulation?->phone;
        $contact = $phone === null ? null : Contact::findByPhone($phone);

        if ($contact === null) {
            return Conversation::query()->whereRaw('1 = 0');
        }

        return static::withLegacy()
            ->where('contact_id', $contact->id)
            ->whereNotNull('closed_at')
            ->orderByDesc('opened_at')
            ->orderByDesc('id');
    }

    /**
     * @param  Builder<Conversation>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereNull('closed_at');
    }

    /**
     * @param  Builder<Conversation>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }

    /**
     * Pinned on top of its board column, for the whole team. Only an open conversation is pinned.
     */
    public function isPinned(): bool
    {
        return $this->isOpen() && $this->pinned_at !== null;
    }

    public function lastActivityAt(): CarbonImmutable
    {
        return $this->last_message_at ?? $this->opened_at;
    }

    public function formattedLastActivity(): string
    {
        $at = LocalTime::of($this->lastActivityAt());

        return $at->isSameDay(LocalTime::now()) ? $at->format('H:i') : $at->format('d/m/Y');
    }

    public function formattedOpenDuration(): string
    {
        $minutes = max(0, (int) floor($this->opened_at->diffInMinutes(now(), absolute: true)));
        $days = intdiv($minutes, 1440);
        $hours = intdiv($minutes % 1440, 60);
        $remainingMinutes = $minutes % 60;

        return $days > 0 ? "{$days}d {$hours}h" : "{$hours}h {$remainingMinutes}m";
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /**
     * @param  Builder<Conversation>  $query
     */
    #[Scope]
    protected function assignedTo(Builder $query, User $user): void
    {
        $query->where('assigned_user_id', $user->id);
    }

    /**
     * Open conversations without an attendant that already left the AI stage.
     *
     * @param  Builder<Conversation>  $query
     */
    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->whereNull('closed_at')
            ->whereNull('assigned_user_id')
            ->whereHas('stage', fn (Builder $stageQuery) => $stageQuery->where('handled_by_ai', false));
    }

    /**
     * The pending conversations this user is expected to take: those of the stages they are linked
     * to and those of stages nobody is linked to. A user without stages sees all of them.
     *
     * @param  Builder<Conversation>  $query
     */
    #[Scope]
    protected function pendingFor(Builder $query, User $user): void
    {
        $query->pending()->when(
            $user->stageIds() !== [],
            fn (Builder $scoped) => $scoped->where(
                fn (Builder $stages) => $stages->whereIn('stage_id', $user->stageIds())->orWhereDoesntHave('stage.users'),
            ),
        );
    }

    /**
     * @param  Builder<Conversation>  $query
     */
    #[Scope]
    protected function closed(Builder $query): void
    {
        $query->whereNotNull('closed_at');
    }

    /**
     * @param  Builder<Conversation>  $query
     */
    #[Scope]
    protected function closedByAi(Builder $query): void
    {
        $query->where('closed_by_ai', true);
    }

    /**
     * @param  Builder<Conversation>  $query
     */
    #[Scope]
    protected function closedByAiPendingReview(Builder $query): void
    {
        $query->where('closed_by_ai', true)->whereNull('ai_closure_reviewed_at');
    }

    /**
     * Open conversations with the Bela whose lead has waited longer than `services.bela.reply_alert_minutes`
     * (but less than a day, so old ones parked in the stage are not swept in), not warned about yet; after a
     * request of the team the Bela gets the same time again.
     *
     * @param  Builder<Conversation>  $query
     */
    #[Scope]
    protected function awaitingAiReplyTooLong(Builder $query): void
    {
        $limit = now()->subMinutes(max(1, (int) config('services.bela.reply_alert_minutes')));

        $query->whereNull('closed_at')
            ->whereHas('stage', fn (Builder $stage) => $stage->where('handled_by_ai', true))
            ->where('awaiting_reply_since', '<', $limit)
            ->where('awaiting_reply_since', '>', now()->subDay())
            ->whereNull('ai_reply_failed_at')
            ->where(fn (Builder $requested) => $requested->whereNull('ai_reply_requested_at')->orWhere('ai_reply_requested_at', '<', $limit));
    }

    /**
     * @param  Builder<Conversation>  $query
     */
    #[Scope]
    protected function aiReplyFailed(Builder $query): void
    {
        $query->whereNotNull('ai_reply_failed_at');
    }

    public function hasAiReplyFailure(): bool
    {
        return $this->ai_reply_failed_at !== null;
    }

    /**
     * Open, with the Bela and the lead waiting: the only state where "the Bela did not answer" holds.
     */
    private function stillWaitsForAi(): bool
    {
        $attributes = $this->getAttributes();

        if (($attributes['closed_at'] ?? null) !== null
            || ($attributes['awaiting_reply_since'] ?? null) === null
            || ($attributes['stage_id'] ?? null) === null) {
            return false;
        }

        return Stage::query()->whereKey($attributes['stage_id'])->where('handled_by_ai', true)->exists();
    }

    public function wasClosedByAi(): bool
    {
        return $this->closed_by_ai;
    }

    public function aiMessagesCount(): int
    {
        return $this->messages()->where('type', MessageType::Ai)->count();
    }

    public function isHandledByAi(): bool
    {
        return $this->stage !== null && $this->stage->handled_by_ai;
    }

    /**
     * The name of the stage to show; a closed conversation whose stage was deleted has none.
     */
    public function stageLabel(): string
    {
        return $this->stage === null ? self::NO_STAGE_LABEL : $this->stage->name;
    }

    /**
     * The badge color of the stage, gray when there is none.
     *
     * @return array<int|string, string>|string
     */
    public function stageBadgeColor(): array|string
    {
        return $this->stage === null ? 'gray' : Color::hex($this->stage->color);
    }

    /**
     * Whether the team should notice this conversation: open, outside the AI stage,
     * with unread lead messages or freshly handed over by the AI.
     */
    public function needsAttention(): bool
    {
        return $this->isOpen()
            && ! $this->isHandledByAi()
            && ($this->unread_count > 0 || $this->wasHandedOff());
    }

    /**
     * Handed over by the AI and not yet taken by anyone.
     */
    public function wasHandedOff(): bool
    {
        return $this->handed_off_at !== null;
    }

    public function isPending(): bool
    {
        return $this->isOpen() && $this->assigned_user_id === null && ! $this->isHandledByAi();
    }

    /**
     * Whether attendants may send messages and transfer this conversation.
     */
    public function isWritable(): bool
    {
        return $this->isOpen() && ! $this->isHandledByAi();
    }

    /**
     * Update the preview and last activity time from a message that counts as activity.
     */
    public function recordActivity(Message $message): void
    {
        if (! $message->type->countsAsActivity()) {
            return;
        }

        // The client waits from their first unanswered message; any reply of the team or of the AI ends it.
        $awaitingSince = $message->type === MessageType::Inbound
            ? ($this->awaiting_reply_since ?? $message->created_at)
            : null;

        $this->forceFill([
            'last_message_preview' => Str::limit($message->body, 120),
            'last_message_at' => $message->created_at,
            'awaiting_reply_since' => $awaitingSince,
        ])->save();
    }
}
