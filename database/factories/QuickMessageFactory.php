<?php

namespace Database\Factories;

use App\Models\Message;
use App\Models\QuickMessage;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * @extends Factory<QuickMessage>
 */
class QuickMessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => 'Mensagem '.fake()->unique()->numerify('#####'),
            'body' => 'Olá! Aqui é a Seu Transfer. Como podemos ajudar?',
            'is_active' => true,
            'created_by_user_id' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => ['is_active' => false]);
    }

    /**
     * Writes fake JPEGs on the media disk (fake it in tests) and fills the ordered list.
     */
    public function withImages(int $count = 1): static
    {
        return $this->state(function (array $attributes) use ($count): array {
            $paths = [];
            for ($i = 0; $i < $count; $i++) {
                $paths[] = Storage::disk(Message::MEDIA_DISK)->putFileAs(
                    QuickMessage::IMAGE_DIRECTORY,
                    UploadedFile::fake()->image('photo.jpg'),
                    Str::uuid().'.jpg',
                );
            }

            return ['images' => $paths];
        });
    }
}
