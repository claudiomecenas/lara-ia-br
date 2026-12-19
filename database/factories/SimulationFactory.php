<?php

namespace Database\Factories;

use App\Enums\SimulationMode;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Simulation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Simulation>
 */
class SimulationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory()->simulation()->for(Contact::factory()->simulation()),
            'user_id' => User::factory(),
            'mode' => SimulationMode::New,
            'phone' => null,
            'client_name' => null,
            'outcome' => null,
            'closing_reason' => null,
            'ai_messages' => 0,
            'verdict' => null,
            'comment' => null,
            'finished_at' => null,
        ];
    }
}
