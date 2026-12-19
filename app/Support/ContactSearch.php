<?php

namespace App\Support;

use App\Models\Contact;
use App\Services\LaraTransfer\LaraTransferClient;
use App\Services\LaraTransfer\LaraTransferUnavailable;

/**
 * Busca por nome (ou telefone) entre os clientes do LaraTransfer e os contatos reais do Lara Atende,
 * para escolher o telefone de quem será simulado. Cliente vence contato com o mesmo telefone.
 */
final class ContactSearch
{
    private const int LIMIT = 20;

    private const int MIN_LENGTH = 2;

    private bool $unavailable = false;

    public function __construct(private readonly LaraTransferClient $client) {}

    /**
     * @return list<array{phone: string, name: string, source: 'client'|'contact', label: string}>
     */
    public function search(string $query): array
    {
        $this->unavailable = false;
        $query = trim($query);

        if (mb_strlen($query) < self::MIN_LENGTH) {
            return [];
        }

        /** @var array<string, array{phone: string, name: string, source: 'client'|'contact', label: string}> $results */
        $results = [];

        foreach ($this->clients($query) as $client) {
            $results[$client['phone']] ??= $this->entry($client['phone'], $client['name'], 'client');
        }

        foreach ($this->contacts($query) as $contact) {
            $results[$contact->phone] ??= $this->entry($contact->phone, $contact->name, 'contact');
        }

        return array_slice(array_values($results), 0, self::LIMIT);
    }

    /**
     * Se o LaraTransfer falhou na última busca (a tela avisa que só os contatos apareceram).
     */
    public function unavailable(): bool
    {
        return $this->unavailable;
    }

    /**
     * @return list<array{name: string, phone: string}>
     */
    private function clients(string $query): array
    {
        try {
            return $this->client->searchClients($query);
        } catch (LaraTransferUnavailable) {
            $this->unavailable = true;

            return [];
        }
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

    /**
     * @param  'client'|'contact'  $source
     * @return array{phone: string, name: string, source: 'client'|'contact', label: string}
     */
    private function entry(string $phone, string $name, string $source): array
    {
        $kind = $source === 'client' ? 'Cliente' : 'Contato';

        return [
            'phone' => $phone,
            'name' => $name,
            'source' => $source,
            'label' => "{$name} · ".PhoneNormalizer::format($phone)." · {$kind}",
        ];
    }
}
