<?php

namespace App\Support;

use App\Models\Contact;

/**
 * Busca por nome (ou telefone, o principal ou um dos outros números) entre os contatos reais,
 * para escolher o telefone de quem será simulado.
 */
final class ContactSearch
{
    private const int LIMIT = 20;

    private const int MIN_LENGTH = 2;

    /**
     * @return list<array{phone: string, name: string, label: string}>
     */
    public function search(string $query): array
    {
        $query = trim($query);

        if (mb_strlen($query) < self::MIN_LENGTH) {
            return [];
        }

        $results = [];

        foreach ($this->contacts($query) as $contact) {
            $results[] = [
                'phone' => $contact->phone,
                'name' => $contact->name,
                'label' => "{$contact->name} · ".PhoneNormalizer::format($contact->phone),
            ];
        }

        return $results;
    }

    /**
     * @return iterable<Contact>
     */
    private function contacts(string $query): iterable
    {
        $digits = PhoneNormalizer::digits($query);
        $escaped = addcslashes($query, '%_\\');

        return Contact::query()
            ->real()
            ->where(function ($where) use ($escaped, $digits): void {
                $where->whereRaw('unaccent(lower(name)) like unaccent(lower(?))', ["%{$escaped}%"]);

                if ($digits !== '') {
                    $where->orWhere('phone', 'like', "%{$digits}%")
                        ->orWhereHas('phones', fn ($phones) => $phones->where('phone', 'like', "%{$digits}%"));
                }
            })
            ->orderBy('name')
            ->limit(self::LIMIT)
            ->get(['id', 'name', 'phone']);
    }
}
