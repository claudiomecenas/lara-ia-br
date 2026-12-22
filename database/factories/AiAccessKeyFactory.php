<?php

namespace Database\Factories;

use App\Models\AiAccessKey;
use App\Models\Conversation;
use App\Support\Ai\AiAccessKeys;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AiAccessKey>
 */
class AiAccessKeyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'key_hash' => hash('sha256', Str::random(54)),
            'expires_at' => now()->addMinutes(AiAccessKeys::VALIDITY_MINUTES),
            'recorded_message_id' => null,
        ];
    }
}
