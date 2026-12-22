<?php

namespace App\Http\Resources\Integrations;

use App\Enums\MessageType;
use App\Models\AiKnowledge;
use App\Models\Conversation;
use App\Models\Message;
use App\Support\Ai\AiSettings;
use App\Support\Ai\PromptBuilder;
use App\Support\AiMessageBudget;
use App\Support\LocalTime;
use App\Support\TenantSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * What the n8n needs about a conversation: its state and, when asked, the whole current
 * history plus the previous conversations of the contact in the same cut the Chat shows.
 */
class ConversationStateResource extends JsonResource
{
    /** Previous conversations returned: the first in full, the next ones as summaries. */
    public const int PREVIOUS_LIMIT = 3;

    private function __construct(private Conversation $conversation, private bool $withHistory)
    {
        parent::__construct($conversation);
    }

    public static function state(Conversation $conversation): self
    {
        return new self($conversation, false);
    }

    public static function withHistory(Conversation $conversation): self
    {
        return new self($conversation, true);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = ['conversation' => self::summary($this->conversation)];

        if (! $this->withHistory) {
            return $data;
        }

        $previous = self::previousQuery($this->conversation)
            ->with('closingReason')
            ->limit(self::PREVIOUS_LIMIT + 1)
            ->get();
        $ai = AiSettings::current();

        return [
            ...$data,
            'history' => self::history($this->conversation, true),
            'previous' => self::previous($previous->take(self::PREVIOUS_LIMIT)->values()),
            'has_more_previous' => $previous->count() > self::PREVIOUS_LIMIT,
            'ai_messages' => Arr::except(AiMessageBudget::for($this->conversation), ['limit_reached']),
            'ai' => [
                'name' => $ai->name,
                'google_reviews_url' => $ai->googleReviewsUrl,
                'business_hours' => $ai->businessHours,
            ],
            // The parts of the company come filled in; the placeholders of the turn are left for the n8n.
            'prompt' => PromptBuilder::build($ai),
            'knowledge' => self::knowledge($this->conversation),
            'now' => LocalTime::now()->toIso8601String(),
            'timezone' => TenantSettings::displayTimezone(),
        ];
    }

    /**
     * What the team taught the AI and is in force, in a stable order so the n8n can cache it. A simulated
     * conversation also gets what is still under test; a real one never does.
     *
     * @return list<array{title: string, keywords: string|null, content: string}>
     */
    private static function knowledge(Conversation $conversation): array
    {
        $records = AiKnowledge::inForce($conversation->is_simulation)->orderBy('title')->orderBy('id')->get();

        return array_values($records->map(fn (AiKnowledge $knowledge): array => [
            'title' => $knowledge->title,
            'keywords' => $knowledge->keywords,
            'content' => $knowledge->content,
        ])->all());
    }

    /**
     * @return array<string, mixed>
     */
    public static function summary(Conversation $conversation): array
    {
        $conversation->loadMissing(['contact', 'stage', 'closingReason']);

        return [
            'id' => $conversation->id,
            'with_ai' => $conversation->isOpen() && $conversation->isHandledByAi(),
            'closed' => ! $conversation->isOpen(),
            'closing_reason' => $conversation->closingReason?->name,
            // Null on a closed conversation whose stage was deleted.
            'stage' => $conversation->stage?->name,
            'returning' => self::previousQuery($conversation)->exists(),
            'is_simulation' => $conversation->is_simulation,
            'whatsapp' => self::whatsapp($conversation),
            'contact' => [
                'id' => $conversation->contact->id,
                'name' => $conversation->contact->name,
                'phone' => $conversation->contact->phone,
            ],
        ];
    }

    /**
     * The company number the replies of this conversation go out by, so the n8n sends by it.
     *
     * @return array{phone_number_id: string, label: string}|null
     */
    private static function whatsapp(Conversation $conversation): ?array
    {
        $number = $conversation->is_simulation ? null : $conversation->sendingNumber();

        return $number === null ? null : ['phone_number_id' => $number->phone_number_id, 'label' => $number->label];
    }

    /**
     * A simulation's contact is synthetic: its chain is the real contact's, by `simulations.phone`.
     *
     * @return Builder<Conversation>
     */
    private static function previousQuery(Conversation $conversation): Builder
    {
        return $conversation->is_simulation
            ? Conversation::realPreviousOf($conversation)
            : Conversation::previousOf($conversation);
    }

    /**
     * Every message the AI should read (no events), oldest first, capped at the configured maximum. The team's
     * guidance (notes written while the AI attended) only when asked (the current conversation).
     *
     * @return array<int, mixed>
     */
    private static function history(Conversation $conversation, bool $withGuidance): array
    {
        $limit = max(1, (int) config('services.n8n.history_max_messages'));

        $messages = $conversation->messages()
            ->where('type', '!=', MessageType::Event)
            ->with('replyTo')
            ->latest('id')
            ->limit($limit)
            ->get()
            ->reverse()
            ->values();

        // The AI reads only the guidance written while it attended, and only in the current conversation;
        // every other team note (written by the team after taking over, transfer notes) never reaches it.
        $messages = $messages
            ->reject(fn (Message $message): bool => $message->isAlertNote() || ($message->isTeamNote() && ! ($withGuidance && $message->isAiGuidance())))
            ->values();

        return MessageResource::collection($messages)->resolve();
    }

    /**
     * @param  Collection<int, Conversation>  $previous
     * @return array<int, array<string, mixed>>
     */
    private static function previous(Collection $previous): array
    {
        return $previous->map(fn (Conversation $conversation, int $index): array => [
            'id' => $conversation->id,
            'opened_at' => $conversation->opened_at->toIso8601String(),
            'closed_at' => $conversation->closed_at?->toIso8601String(),
            'reason' => $conversation->closingReason?->name,
            'summary' => $conversation->summary,
            ...($index === 0 ? ['messages' => self::history($conversation, false)] : []),
        ])->values()->all();
    }
}
