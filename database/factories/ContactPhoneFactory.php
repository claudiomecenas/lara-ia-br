<?php

namespace Database\Factories;

use App\Enums\ContactPhoneKind;
use App\Models\Contact;
use App\Models\ContactPhone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactPhone>
 */
class ContactPhoneFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'contact_id' => Contact::factory(),
            'phone' => '+5511'.fake()->unique()->numerify('9########'),
            'kind' => ContactPhoneKind::Previous,
            'created_by_user_id' => null,
        ];
    }
}
