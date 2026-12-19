<?php

namespace Database\Factories;

use App\Models\WhatsappNumber;
use App\Models\WhatsappTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WhatsappTemplate>
 */
class WhatsappTemplateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'whatsapp_number_id' => WhatsappNumber::factory(),
            'name' => 'retomada_'.fake()->unique()->numerify('###'),
            'language' => 'pt_BR',
            'category' => 'utility',
            'body' => 'Olá! Aqui é a Seu Transfer. Podemos continuar o seu atendimento?',
            'uses_contact_name' => false,
            'uses_attendant_name' => false,
            'is_active' => true,
        ];
    }

    public function withContactName(): static
    {
        return $this->state(fn (array $attributes): array => [
            'body' => 'Olá, {{1}}! Aqui é a Seu Transfer. Podemos continuar o seu atendimento?',
            'uses_contact_name' => true,
        ]);
    }

    public function marketing(): static
    {
        return $this->state(fn (array $attributes): array => ['category' => 'marketing']);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => ['is_active' => false]);
    }
}
