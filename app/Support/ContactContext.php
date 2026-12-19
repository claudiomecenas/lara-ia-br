<?php

namespace App\Support;

use App\Models\Contact;
use App\Models\Conversation;
use App\Services\LaraTransfer\ClientLookup;
use App\Services\LaraTransfer\LaraTransferClient;
use Throwable;

/**
 * Foto do contato tirada quando a conversa abre: lead novo, lead que volta ou cliente com
 * transfers no LaraTransfer. Fica em `conversations.contact_context` e vai para a Bela pela API.
 * Falha do LaraTransfer nunca impede o atendimento: a foto sai com `lookup: unavailable`.
 */
class ContactContext
{
    public const string KIND_NEW = 'new';

    public const string KIND_RETURNING = 'returning';

    public const string KIND_CLIENT = 'client';

    public const string LOOKUP_OK = 'ok';

    public const string LOOKUP_UNAVAILABLE = 'unavailable';

    public const string LOOKUP_UNCONFIGURED = 'unconfigured';

    public function __construct(private LaraTransferClient $client) {}

    /**
     * Consulta o LaraTransfer, grava a foto na conversa e a devolve. Nunca lança.
     * Na simulação o contato é sintético: quem chama passa o telefone real (`simulations.phone`)
     * e as conversas anteriores contam as do contato real.
     *
     * @return array{kind: string, lookup: string, previous_conversations: int, client: array<string, mixed>|null, fetched_at: string}
     */
    public function capture(Conversation $conversation, ?string $phone = null): array
    {
        $conversation->loadMissing('contact');

        [$lookup, $found] = $this->lookup($phone ?? $conversation->contact->phone);

        // A merged client or one whose phone was changed here may still be known there by another
        // number while the correction travels: try them, most recent first, only after an answer.
        if ($lookup === self::LOOKUP_OK && $found === null) {
            [$lookup, $found] = $this->lookupOtherNumbers($conversation->contact);
        }
        $previous = $this->previousCount($conversation);

        $kind = match (true) {
            $found !== null && $found->transfersCount >= 1 => self::KIND_CLIENT,
            $previous > 0, $conversation->jetsales_ticket_id !== null => self::KIND_RETURNING,
            default => self::KIND_NEW,
        };

        $context = [
            'kind' => $kind,
            'lookup' => $lookup,
            'previous_conversations' => $previous,
            'client' => $found?->toArray(),
            'fetched_at' => now()->toIso8601String(),
        ];

        try {
            $conversation->forceFill(['contact_context' => $context])->save();
        } catch (Throwable $e) {
            report($e);
        }

        return $context;
    }

    /** A última consulta ao LaraTransfer falhou; vale tentar de novo. */
    public static function isUnavailable(Conversation $conversation): bool
    {
        return ($conversation->contact_context['lookup'] ?? null) === self::LOOKUP_UNAVAILABLE;
    }

    private function previousCount(Conversation $conversation): int
    {
        return ($conversation->is_simulation
            ? Conversation::realPreviousOf($conversation)
            : Conversation::previousOf($conversation))->count();
    }

    /**
     * @return array{0: string, 1: ClientLookup|null}
     */
    private function lookupOtherNumbers(Contact $contact): array
    {
        $phones = $contact->phones()->latest('created_at')->latest('id')->pluck('phone');

        foreach ($phones as $phone) {
            [$lookup, $found] = $this->lookup($phone);

            if ($lookup !== self::LOOKUP_OK || $found !== null) {
                return [$lookup, $found];
            }
        }

        return [self::LOOKUP_OK, null];
    }

    /**
     * @return array{0: string, 1: ClientLookup|null}
     */
    private function lookup(string $phone): array
    {
        try {
            if (! $this->client->isConfigured()) {
                return [self::LOOKUP_UNCONFIGURED, null];
            }

            return [self::LOOKUP_OK, $this->client->findByPhone($phone)];
        } catch (Throwable $e) {
            report($e);

            return [self::LOOKUP_UNAVAILABLE, null];
        }
    }
}
