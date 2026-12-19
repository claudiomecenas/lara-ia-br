<?php

namespace App\Support;

use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\ClosingReason;

/**
 * Maps the closing reason keys the AI may send to the team's closing reasons (by name).
 */
class AiClosingReasons
{
    /** Key used by the system when the lead stops answering; the AI cannot choose it. */
    public const string NO_REPLY = 'no_reply';

    /**
     * @return array<string, string>
     */
    public static function map(): array
    {
        /** @var array<string, string> $map */
        $map = config('services.n8n.closing_reasons', []);

        return $map;
    }

    /**
     * Keys the AI is allowed to send through the API.
     *
     * @return list<string>
     */
    public static function apiKeys(): array
    {
        return array_values(array_filter(
            array_keys(self::map()),
            fn (string $key): bool => $key !== self::NO_REPLY,
        ));
    }

    public static function resolve(string $key): ClosingReason
    {
        $name = self::map()[$key] ?? null;

        $reason = $name === null ? null : ClosingReason::query()->where('name', $name)->first();

        if ($reason === null) {
            throw new ConversationActionNotAllowed('Motivo de fechamento desconhecido');
        }

        if (! $reason->is_active) {
            throw new ConversationActionNotAllowed('Motivo de fechamento inativo');
        }

        return $reason;
    }
}
