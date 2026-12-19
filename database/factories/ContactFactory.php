<?php

namespace Database\Factories;

use App\Enums\ContactSource;
use App\Enums\LaraTransferClientType;
use App\Enums\MarketingConsent;
use App\Models\Contact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contact>
 */
class ContactFactory extends Factory
{
    /**
     * Next synthetic phone of the simulator range (+55119 followed by 8 digits).
     */
    private static int $simulationPhoneSequence = 0;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '+55'.fake()->unique()->numerify('11#########'),
            'city' => null,
            'uf_is_manual' => false,
            'person_type' => null,
            'birthday' => null,
            'marketing_consent' => MarketingConsent::Unknown,
            'marketing_consent_at' => null,
        ];
    }

    /**
     * A synthetic contact of the Bela simulator, with a phone from the reserved range.
     */
    public function simulation(): static
    {
        return $this->state(fn (array $attributes): array => [
            'phone' => sprintf('+55119%08d', ++self::$simulationPhoneSequence),
            'is_simulation' => true,
            'source' => ContactSource::Simulation,
        ]);
    }

    public function jetsales(): static
    {
        return $this->state(fn (array $attributes): array => [
            'source' => ContactSource::JetSales,
            'jetsales_id' => fake()->unique()->numberBetween(1000, 9999999),
        ]);
    }

    public function laraTransferClient(int $transfers = 1, LaraTransferClientType $type = LaraTransferClientType::PF): static
    {
        return $this->state(fn (array $attributes): array => [
            'source' => ContactSource::LaraTransfer,
            'laratransfer_client_id' => fake()->unique()->numberBetween(1000, 9999999),
            'laratransfer_transfers' => $transfers,
            'laratransfer_client_type' => $type,
            'laratransfer_synced_at' => now(),
        ]);
    }

    public function whatsapp(): static
    {
        return $this->state(fn (array $attributes): array => ['source' => ContactSource::Whatsapp]);
    }
}
