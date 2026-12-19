<?php

namespace App\Actions\Legacy;

use App\Actions\Atendimento\RecordConversationEvent;
use App\Enums\MessageType;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Support\AwaitingReplyBackfill;
use App\Support\JetSales\LegacyImportReport;
use App\Support\JetSales\LegacyPromotionReport;
use App\Support\Realtime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The cutover from the JetSales: the tickets that were still open there leave the legacy and
 * become open conversations on the board, each in the stage of its department and with its
 * owner, carrying their messages, so the team goes on from where it stopped. A contact that
 * already has an open conversation keeps it; its ticket stays in the legacy, in the history.
 * It writes straight to the table: no event per conversation, one notice to the screens at the end.
 * Never run it together with the legacy import.
 */
class PromoteLegacyConversations
{
    public const string EVENT = 'Atendimento trazido do JetSales';

    public const string NO_ASSIGNEE = 'Sem responsável';

    public const int MAX_UNREAD = 99;

    private LegacyPromotionReport $report;

    /** @var array<int, true> contacts that got a conversation in this run (a dry run writes nothing) */
    private array $promotedContacts = [];

    private ?int $lastPromotedId = null;

    private ?CarbonImmutable $activeSince = null;

    /** @var list<string> lowercase names of the stages whose tickets always go to the board */
    private array $alwaysStages = [];

    public function __construct(private RecordConversationEvent $recordEvent) {}

    /**
     * @param  int|null  $recentDays  only tickets with a message in the last N days; 0 brings all;
     *                                null uses `jetsales.promotion_recent_days`. The stages of
     *                                `jetsales.promotion_always_stages` are never filtered by date.
     */
    public function handle(bool $dryRun = false, ?int $recentDays = null): LegacyPromotionReport
    {
        $recentDays = max(0, $recentDays ?? (int) config('jetsales.promotion_recent_days'));
        $this->activeSince = $recentDays > 0 ? CarbonImmutable::now()->subDays($recentDays) : null;
        $this->alwaysStages = array_values(array_map(mb_strtolower(...), array_filter((array) config('jetsales.promotion_always_stages'), is_string(...))));

        $this->report = new LegacyPromotionReport;
        $this->report->recentDays = $recentDays;
        $this->promotedContacts = [];
        $this->lastPromotedId = null;

        $candidates = Conversation::legacyOnly()
            ->whereIn('jetsales_status', ['open', 'pending'])
            ->whereNull('legacy_kept_reason')
            ->orderByDesc('opened_at')
            ->orderByDesc('id')
            ->pluck('id');

        foreach ($candidates as $conversationId) {
            DB::transaction(fn () => $this->promote((int) $conversationId, $dryRun));
        }

        if (! $dryRun && $this->lastPromotedId !== null) {
            // One notice for the board and one for the lists and counters, which listen to a
            // conversation change: every screen reloads once, whatever the number of conversations.
            Realtime::stagesChanged();
            Realtime::conversationChanged($this->lastPromotedId);
        }

        return $this->report;
    }

    private function promote(int $conversationId, bool $dryRun): void
    {
        $conversation = Conversation::legacyOnly()->with(['stage', 'assignee'])->lockForUpdate()->find($conversationId);

        if ($conversation === null) {
            return;
        }

        $this->report->candidates++;

        $contact = Contact::withTrashed()->findOrFail($conversation->contact_id);

        // Same lock the WhatsApp entry takes: a message arriving now cannot open a second conversation.
        DB::select('select pg_advisory_xact_lock(hashtext(?))', [$contact->phone]);

        $reason = match (true) {
            // The stage was deleted after the import: there is no column to put the card in.
            $conversation->stage === null => 'no_stage',
            $this->isInactive($conversation) => 'inactive',
            $contact->trashed() => 'contact_trashed',
            isset($this->promotedContacts[$contact->id]) => 'older_ticket',
            Conversation::query()->open()->where('contact_id', $contact->id)->exists() => 'has_open_conversation',
            default => null,
        };

        if ($reason !== null) {
            LegacyImportReport::count($this->report->kept, $reason);

            // A contact that already talks to the team, or whose newer ticket went to the board, keeps
            // this one in the legacy for good: a later run must not bring an old ticket back to life
            // once that conversation closes. The trash and the date filter are different: restoring the
            // contact, or asking for more days, is a retry.
            if (! $dryRun && in_array($reason, ['has_open_conversation', 'older_ticket'], true)) {
                DB::table('conversations')->where('id', $conversation->id)->update(['legacy_kept_reason' => $reason]);
            }

            return;
        }

        $stage = $conversation->stage;
        $assignee = $stage->handled_by_ai ? null : $conversation->assignee;
        $lastInboundAt = $this->lastInboundAt($conversation);
        $unread = $this->unreadCount($conversation);
        $windowOpen = $lastInboundAt !== null && $lastInboundAt->addHours(Conversation::WHATSAPP_WINDOW_HOURS)->isFuture();

        $this->promotedContacts[$contact->id] = true;
        $this->report->promoted++;
        $this->report->awaitingReply += $unread > 0 ? 1 : 0;
        $this->report->outsideWindow += $windowOpen ? 0 : 1;
        $this->report->inactiveStage += $stage->is_active ? 0 : 1;
        LegacyImportReport::count($this->report->byStage, $stage->name);
        LegacyImportReport::count($this->report->byAssignee, $assignee === null ? self::NO_ASSIGNEE : $assignee->name);

        if ($dryRun) {
            return;
        }

        DB::table('conversations')->where('id', $conversation->id)->update([
            'is_legacy' => false,
            'closed_at' => null,
            'position' => $this->nextPosition($stage->id),
            'assigned_user_id' => $assignee?->id,
            'unread_count' => $unread,
            'last_inbound_at' => $lastInboundAt,
            'whatsapp_number_id' => null,
            'handed_off_at' => null,
            'updated_at' => now(),
        ]);

        AwaitingReplyBackfill::run($conversation->id);

        $this->recordEvent->handle($conversation, self::EVENT);
        $this->lastPromotedId = $conversation->id;
    }

    /**
     * Whether the ticket is too old for the board: no message since the asked date (a ticket
     * without messages counts from when the JetSales last touched it). Tickets of the stages
     * that always go are never too old.
     */
    private function isInactive(Conversation $conversation): bool
    {
        if ($this->activeSince === null || in_array(mb_strtolower($conversation->stageLabel()), $this->alwaysStages, true)) {
            return false;
        }

        $lastActivity = $conversation->last_message_at ?? $conversation->closed_at ?? $conversation->opened_at;

        return $lastActivity->lt($this->activeSince);
    }

    private function nextPosition(int $stageId): int
    {
        $open = Conversation::query()->open()->where('stage_id', $stageId);

        return $open->exists() ? (int) $open->max('position') + 1 : 0;
    }

    private function lastInboundAt(Conversation $conversation): ?CarbonImmutable
    {
        return Message::query()
            ->where('conversation_id', $conversation->id)
            ->where('type', MessageType::Inbound)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first()
            ?->created_at;
    }

    /**
     * Messages of the client since the last reply of the team (or of the AI): who is waiting.
     */
    private function unreadCount(Conversation $conversation): int
    {
        $lastReply = Message::query()
            ->where('conversation_id', $conversation->id)
            ->whereIn('type', [MessageType::Outbound, MessageType::Ai])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        $waiting = Message::query()
            ->where('conversation_id', $conversation->id)
            ->where('type', MessageType::Inbound)
            ->when($lastReply !== null, fn ($query) => $query->where(fn ($after) => $after
                ->where('created_at', '>', $lastReply?->created_at)
                ->orWhere(fn ($same) => $same->where('created_at', $lastReply?->created_at)->where('id', '>', $lastReply?->id))))
            ->count();

        return min($waiting, self::MAX_UNREAD);
    }
}
