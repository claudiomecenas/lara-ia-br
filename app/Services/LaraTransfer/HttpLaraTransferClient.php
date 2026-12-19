<?php

namespace App\Services\LaraTransfer;

use App\Enums\LaraTransferClientType;
use App\Support\PhoneNormalizer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

final class HttpLaraTransferClient implements LaraTransferClient
{
    /** Chave local => chave no JSON do LaraTransfer. Só estas saem daqui; valores e observações internas nunca. */
    private const array TRANSFER_FIELDS = [
        'date' => 'departure_date',
        'time' => 'departure_time',
        'origin' => 'origin_address',
        'destination' => 'destination_address',
        'pax' => 'pax',
        'bags' => 'bags',
        'stops' => 'stops',
        'round_trip' => 'round_trip',
        'origin_back' => 'origin_back',
        'destination_back' => 'destination_back',
        'car_type' => 'car_type',
        'transfer_type' => 'transfer_type',
        'situation' => 'situation',
    ];

    public function __construct(
        private readonly string $baseUrl,
        private readonly string $token,
        private readonly int $timeout,
        private readonly int $limit,
        private readonly int $syncTimeout = 30,
    ) {}

    public function isConfigured(): bool
    {
        return true;
    }

    public function findByPhone(string $phone): ?ClientLookup
    {
        $response = $this->get('/clients/transfers', ['phone' => $phone, 'limit' => $this->limit]);

        $client = $response->json('client');

        if (! is_array($client)) {
            return null;
        }

        try {
            $since = isset($client['created_at']) && is_string($client['created_at'])
                ? Carbon::parse($client['created_at'])->format('Y-m-d')
                : null;
        } catch (Throwable) {
            $since = null;
        }

        $transfers = [];
        $rows = $response->json('transfers');

        foreach (is_array($rows) ? $rows : [] as $row) {
            if (! is_array($row)) {
                continue;
            }

            $mapped = [];

            foreach (self::TRANSFER_FIELDS as $local => $remote) {
                $mapped[$local] = $row[$remote] ?? null;
            }

            $transfers[] = $mapped;
        }

        return new ClientLookup(
            name: (string) ($client['name'] ?? ''),
            since: $since,
            transfersCount: (int) ($client['transfers_count'] ?? count($transfers)),
            transfers: $transfers,
        );
    }

    public function searchClients(string $query): array
    {
        $rows = $this->get('/clients', ['q' => $query])->json('data');
        $clients = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            if (! is_array($row) || ! is_string($row['phone_number'] ?? null)) {
                continue;
            }

            $phone = PhoneNormalizer::key($row['phone_number']);

            if ($phone === null) {
                continue;
            }

            $clients[] = ['name' => (string) ($row['name'] ?? ''), 'phone' => $phone];
        }

        return $clients;
    }

    public function clientsPage(int $page): ClientsPage
    {
        $response = $this->get('/lara-atende/clients', ['page' => $page], $this->syncTimeout);
        $rows = [];
        $data = $response->json('data');
        $lastPage = $response->json('last_page');
        $total = $response->json('total');

        if (! is_array($data) || ! is_numeric($lastPage) || ! is_numeric($total)) {
            throw new LaraTransferUnavailable("LaraTransfer devolveu uma página inválida (página {$page}).");
        }

        foreach ($data as $row) {
            if (! is_array($row) || ! is_numeric($row['id'] ?? null)) {
                continue;
            }

            $raw = is_scalar($row['phone_number'] ?? null) ? (string) $row['phone_number'] : '';
            $type = is_string($row['client_type'] ?? null) ? LaraTransferClientType::tryFrom($row['client_type']) : null;

            $rows[] = new LaraTransferClientRow(
                id: (int) $row['id'],
                name: is_scalar($row['name'] ?? null) ? (string) $row['name'] : '',
                phone: PhoneNormalizer::key($raw),
                rawPhone: $raw,
                email: is_string($row['email'] ?? null) ? $row['email'] : null,
                city: is_string($row['city'] ?? null) ? $row['city'] : null,
                state: is_string($row['state'] ?? null) ? $row['state'] : null,
                type: $type,
                transfers: is_numeric($row['transfers_count'] ?? null) ? (int) $row['transfers_count'] : 0,
            );
        }

        return new ClientsPage($rows, max(1, (int) $lastPage), (int) $total);
    }

    public function updateClientPhone(int $clientId, string $phone, array $notes): ClientPhoneUpdate
    {
        $response = $this->patch("/lara-atende/clients/{$clientId}/phone", ['phone_number' => $phone, 'notes' => $notes]);

        // Só o 404 com a marca é "cliente não existe"; rota ausente (LaraTransfer ainda sem o deploy) também é 404.
        if ($response->status() === 404 && $response->json('error') === 'client_missing') {
            return new ClientPhoneUpdate(ClientPhoneUpdateStatus::ClientMissing);
        }

        if ($response->status() === 409) {
            $name = $response->json('conflict.name');

            return new ClientPhoneUpdate(ClientPhoneUpdateStatus::PhoneTaken, conflictName: is_scalar($name) ? (string) $name : null);
        }

        if (! $response->successful()) {
            throw new LaraTransferUnavailable('LaraTransfer respondeu HTTP '.$response->status());
        }

        $noteSaved = $response->json('data.note_saved');

        if (! is_bool($noteSaved)) {
            throw new LaraTransferUnavailable('LaraTransfer devolveu uma resposta inválida ao trocar o telefone.');
        }

        return new ClientPhoneUpdate(ClientPhoneUpdateStatus::Updated, $noteSaved);
    }

    /**
     * Não lança por status HTTP: quem chama decide o que 404 e 409 significam.
     *
     * @param  array<string, mixed>  $body
     *
     * @throws LaraTransferUnavailable
     */
    private function patch(string $path, array $body): Response
    {
        try {
            return Http::withToken($this->token)
                ->acceptJson()
                ->timeout($this->timeout)
                ->patch(rtrim($this->baseUrl, '/').$path, $body);
        } catch (ConnectionException $e) {
            throw new LaraTransferUnavailable('LaraTransfer inacessível: '.$e->getMessage(), $e);
        }
    }

    /**
     * @param  array<string, mixed>  $query
     *
     * @throws LaraTransferUnavailable
     */
    private function get(string $path, array $query, ?int $timeout = null): Response
    {
        try {
            $response = Http::withToken($this->token)
                ->acceptJson()
                ->timeout($timeout ?? $this->timeout)
                ->get(rtrim($this->baseUrl, '/').$path, $query);
        } catch (ConnectionException $e) {
            throw new LaraTransferUnavailable('LaraTransfer inacessível: '.$e->getMessage(), $e);
        }

        if (! $response->successful()) {
            throw new LaraTransferUnavailable('LaraTransfer respondeu HTTP '.$response->status());
        }

        return $response;
    }
}
