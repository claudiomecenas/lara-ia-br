<?php

namespace Database\Factories;

use App\Enums\AiKnowledgeStatus;
use App\Models\AiKnowledge;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiKnowledge>
 */
class AiKnowledgeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => 'Evento '.fake()->unique()->numerify('#####'),
            'keywords' => null,
            'content' => 'Festival de exemplo no Autódromo de Interlagos, em São Paulo.',
            'status' => AiKnowledgeStatus::Active,
            'expires_on' => null,
            'created_by_user_id' => null,
            'updated_by_user_id' => null,
        ];
    }

    public function testing(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => AiKnowledgeStatus::Testing]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => AiKnowledgeStatus::Inactive]);
    }
}
