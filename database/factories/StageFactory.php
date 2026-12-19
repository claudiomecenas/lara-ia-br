<?php

namespace Database\Factories;

use App\Models\Stage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Stage>
 */
class StageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => mb_strtoupper(fake()->unique()->word()),
            'color' => fake()->hexColor(),
            'is_active' => true,
            'handled_by_ai' => false,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }

    public function handledByAi(): static
    {
        return $this->state(fn (array $attributes): array => [
            'handled_by_ai' => true,
        ]);
    }
}
