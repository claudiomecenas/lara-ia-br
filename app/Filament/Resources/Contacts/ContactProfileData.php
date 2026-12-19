<?php

namespace App\Filament\Resources\Contacts;

/**
 * Picks the profile fields of a Contacts form state, in the shape the UpdateContactProfile Action takes.
 */
final class ContactProfileData
{
    /**
     * @param  array<string, mixed>  $data
     * @return array{name: string, uf: ?string, city: ?string, person_type: ?string, birthday: ?string, marketing_consent: string}
     */
    public static function from(array $data): array
    {
        return [
            'name' => self::text($data['name'] ?? null) ?? '',
            'uf' => self::text($data['uf'] ?? null),
            'city' => self::text($data['city'] ?? null),
            'person_type' => self::text($data['person_type'] ?? null),
            'birthday' => self::text($data['birthday'] ?? null),
            'marketing_consent' => self::text($data['marketing_consent'] ?? null) ?? 'unknown',
        ];
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
