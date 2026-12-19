<?php

namespace Database\Factories;

use App\Models\ClosingReason;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClosingReason>
 */
class ClosingReasonFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Motivo '.fake()->unique()->numberBetween(1, 100000),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => ['is_active' => false]);
    }
}
