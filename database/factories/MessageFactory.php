<?php

namespace Database\Factories;

use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Support\Ai\AiSettings;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'type' => MessageType::Inbound,
            'kind' => MessageKind::Text,
            'user_id' => null,
            'sender_name' => null,
            'body' => fake()->sentence(8),
            'wamid' => null,
            'media_path' => null,
            'media_mime' => null,
            'meta' => null,
            'whatsapp_number_id' => null,
            'reply_to_message_id' => null,
        ];
    }

    public function withWamid(string $wamid): static
    {
        return $this->state(fn (array $attributes): array => ['wamid' => $wamid]);
    }

    public function audio(string $mediaId = 'media-audio-1'): static
    {
        return $this->state(fn (array $attributes): array => [
            'kind' => MessageKind::Audio,
            'body' => 'Transcrevendo…',
            'meta' => ['media_id' => $mediaId, 'mime' => 'audio/ogg', 'transcription' => Message::TRANSCRIPTION_PENDING],
        ]);
    }

    public function image(string $mediaId = 'media-image-1', ?string $caption = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'kind' => MessageKind::Image,
            'body' => $caption ?? '[Imagem]',
            'meta' => ['media_id' => $mediaId, 'mime' => 'image/jpeg', 'caption' => $caption],
        ]);
    }

    public function document(string $mediaId = 'media-document-1', string $filename = 'contrato.pdf'): static
    {
        return $this->state(fn (array $attributes): array => [
            'kind' => MessageKind::Document,
            'body' => $filename,
            'meta' => ['media_id' => $mediaId, 'mime' => 'application/pdf', 'filename' => $filename],
        ]);
    }

    public function stored(string $path, string $mime): static
    {
        return $this->state(fn (array $attributes): array => ['media_path' => $path, 'media_mime' => $mime]);
    }

    public function outbound(User $user): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => MessageType::Outbound,
            'user_id' => $user->id,
            'sender_name' => $user->name,
        ]);
    }

    public function ai(?string $name = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => MessageType::Ai,
            'sender_name' => $name ?? AiSettings::name(),
        ]);
    }

    public function note(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => MessageType::Note,
        ]);
    }

    public function event(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => MessageType::Event,
        ]);
    }
}
