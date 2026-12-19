<?php

namespace App\Services\LaraTransfer;

/**
 * Ligado enquanto não há URL do LaraTransfer: a consulta por telefone falha e a Bela segue sem o histórico
 * do cliente; a busca por nome não acha cliente nenhum (só os contatos locais aparecem).
 */
final class UnconfiguredLaraTransferClient implements LaraTransferClient
{
    public function isConfigured(): bool
    {
        return false;
    }

    public function findByPhone(string $phone): ?ClientLookup
    {
        throw new LaraTransferUnavailable('LaraTransfer não configurado');
    }

    public function searchClients(string $query): array
    {
        return [];
    }

    public function clientsPage(int $page): ClientsPage
    {
        throw new LaraTransferUnavailable('LaraTransfer não configurado.');
    }

    public function updateClientPhone(int $clientId, string $phone, array $notes): ClientPhoneUpdate
    {
        throw new LaraTransferUnavailable('LaraTransfer não configurado.');
    }
}
