<?php

namespace App\Services\LaraTransfer;

interface LaraTransferClient
{
    public function isConfigured(): bool;

    /**
     * Cliente do LaraTransfer dono do telefone (E.164 com +) e seus últimos transfers; null quando não é cliente.
     *
     * @throws LaraTransferUnavailable
     */
    public function findByPhone(string $phone): ?ClientLookup;

    /**
     * Clientes do LaraTransfer cujo nome (ou telefone) casa com a busca, até 20, com o telefone canônico.
     * A busca não distingue maiúsculas nem acentos; no LaraTransfer isso vem da collation `utf8mb4_unicode_ci` do MySQL.
     * Os que não têm telefone normalizável ficam de fora.
     *
     * @return list<array{name: string, phone: string}>
     *
     * @throws LaraTransferUnavailable
     */
    public function searchClients(string $query): array;

    /**
     * One page (500 per page) of every client of LaraTransfer, for the daily sync.
     *
     * @throws LaraTransferUnavailable
     */
    public function clientsPage(int $page): ClientsPage;

    /**
     * Troca o telefone do cadastro do cliente no LaraTransfer (E.164 com +) e grava as notas, uma por linha.
     * Telefone já usado por outro cliente (409) e cliente que não existe mais (404 com `error: client_missing`) voltam como status;
     * qualquer outro 404 (rota ausente) é indisponibilidade.
     *
     * @param  list<string>  $notes
     *
     * @throws LaraTransferUnavailable rede, 5xx, 401, resposta inválida, não configurado
     */
    public function updateClientPhone(int $clientId, string $phone, array $notes): ClientPhoneUpdate;
}
