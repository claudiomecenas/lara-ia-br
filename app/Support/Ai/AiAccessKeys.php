<?php

namespace App\Support\Ai;

use App\Models\AiAccessKey;
use SensitiveParameter;

/**
 * The access key each call to the n8n carries, so the flow reaches the API of the company with nothing of the
 * company stored in it. A key opens only the conversation of its call, for ten minutes. It lives in the database
 * of the started company, so it means nothing in another one, and only its hash is stored: the plain key goes in
 * the body of the call and nowhere else (never to a log, an event or a response).
 */
final class AiAccessKeys
{
    public const int VALIDITY_MINUTES = 10;

    /** The header the n8n sends the key back in. */
    public const string HEADER = 'X-Ai-Access-Key';

    /** The field of the body of the call that carries the key. */
    public const string BODY_FIELD = 'access_key';

    private const int RANDOM_BYTES = 40;

    /**
     * Creates a key for the conversation and returns it in plain text, the only time it can be read. Each issue
     * also deletes the keys that expired longer ago than the validity.
     */
    public static function issue(int $conversationId): string
    {
        AiAccessKey::query()->where('expires_at', '<', now()->subMinutes(self::VALIDITY_MINUTES))->delete();

        $key = rtrim(strtr(base64_encode(random_bytes(self::RANDOM_BYTES)), '+/', '-_'), '=');

        AiAccessKey::query()->create([
            'conversation_id' => $conversationId,
            'key_hash' => self::hash($key),
            'expires_at' => now()->addMinutes(self::VALIDITY_MINUTES),
        ]);

        return $key;
    }

    /**
     * The row of a key of this company still valid, or null.
     */
    public static function resolve(#[SensitiveParameter] ?string $key): ?AiAccessKey
    {
        if ($key === null || $key === '') {
            return null;
        }

        return AiAccessKey::query()
            ->where('key_hash', self::hash($key))
            ->where('expires_at', '>', now())
            ->first();
    }

    private static function hash(#[SensitiveParameter] string $key): string
    {
        return hash('sha256', $key);
    }
}
