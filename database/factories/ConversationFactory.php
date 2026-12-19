<?php

namespace Database\Factories;

use App\Models\ClosingReason;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use App\Models\WhatsappNumber;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Conversation>
 */
class ConversationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'contact_id' => Contact::factory(),
            'stage_id' => Stage::factory(),
            'assigned_user_id' => null,
            'last_message_preview' => fake()->sentence(6),
            'last_message_at' => now(),
            'unread_count' => 0,
            'opened_at' => now()->subHours(2),
            'closed_at' => null,
            'handed_off_at' => null,
            'awaiting_reply_since' => null,
        ];
    }

    public function closed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'closed_at' => now(),
            'closing_reason_id' => ClosingReason::factory(),
            'closed_by_user_id' => User::factory(),
            'summary' => fake()->sentence(10),
        ]);
    }

    public function closedByAi(): static
    {
        return $this->closed()->state(fn (array $attributes): array => [
            'closed_by_ai' => true,
            'closed_by_user_id' => null,
            'ai_closure_reviewed_at' => null,
        ]);
    }

    /**
     * A conversation of the Bela simulator, hidden by the global scope.
     */
    public function simulation(): static
    {
        return $this->state(fn (array $attributes): array => ['is_simulation' => true]);
    }

    /**
     * A ticket imported from the JetSales: an archive, hidden by the global scope.
     */
    public function legacy(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_legacy' => true,
            'closed_at' => now(),
            'closing_reason_id' => null,
            'closed_by_user_id' => null,
            'summary' => null,
            'jetsales_ticket_id' => fake()->unique()->numberBetween(1_000_000, 9_999_999),
            'jetsales_status' => 'closed',
        ]);
    }

    /**
     * The client wrote less than 24 hours ago: free text can be sent over WhatsApp.
     */
    public function withWindowOpen(?WhatsappNumber $number = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'last_inbound_at' => now()->subHour(),
            'whatsapp_number_id' => $number?->id,
        ]);
    }

    public function openedAt(CarbonImmutable $at): static
    {
        return $this->state(fn (array $attributes): array => ['opened_at' => $at]);
    }

    public function awaitingReplySince(CarbonImmutable $at): static
    {
        return $this->state(fn (array $attributes): array => ['awaiting_reply_since' => $at]);
    }

    /**
     * bela:watch-replies found the lead waiting too long for the Bela.
     */
    public function aiReplyFailed(?CarbonImmutable $at = null): static
    {
        return $this->state(fn (array $attributes): array => ['ai_reply_failed_at' => $at ?? now()]);
    }

    public function pinnedBy(User $user): static
    {
        return $this->state(fn (): array => ['pinned_at' => now(), 'pinned_by_user_id' => $user->id]);
    }

    public function assignedTo(User $user): static
    {
        return $this->state(fn (array $attributes): array => [
            'assigned_user_id' => $user->id,
        ]);
    }
}
