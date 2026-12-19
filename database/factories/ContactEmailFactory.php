<?php

namespace Database\Factories;

use App\Enums\ContactEmailSource;
use App\Models\Contact;
use App\Models\ContactEmail;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactEmail>
 */
class ContactEmailFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'contact_id' => Contact::factory(),
            'email' => fake()->unique()->userName().'@exemplo.com',
            'source' => ContactEmailSource::Manual,
            'message_id' => null,
            'removed_at' => null,
            'removed_by_user_id' => null,
            'alert' => null,
            'alert_conversation_id' => null,
            'reviewed_at' => null,
            'reviewed_by_user_id' => null,
        ];
    }

    public function removed(): static
    {
        return $this->state(fn (array $attributes): array => ['removed_at' => now()]);
    }
}
