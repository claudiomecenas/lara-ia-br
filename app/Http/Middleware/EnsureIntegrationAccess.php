<?php

namespace App\Http\Middleware;

use App\Support\Ai\AiAccessKeys;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate of the API routes the AI flow calls back (CT-05). The caller proves itself with the access key of its call,
 * in `X-Ai-Access-Key`; a key opens only the routes of its own conversation, and it is looked up in the database of
 * the company of the host, so the key of another company does not exist here. A request that brings the header is
 * judged by the key alone. Without it, the secret of the API still counts (`EnsureIntegrationSecret`), but on a
 * route in the `key` mode (`integration.access:key`), which takes only the key.
 */
class EnsureIntegrationAccess
{
    /** The request attribute with the resolved `App\Models\AiAccessKey`. */
    public const string ATTRIBUTE = 'ai_access_key';

    private const string KEY_ONLY = 'key';

    private const string REFUSED = 'Chave de acesso inválida.';

    public function __construct(private readonly EnsureIntegrationSecret $secret) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        if (! $request->headers->has(AiAccessKeys::HEADER)) {
            abort_if($mode === self::KEY_ONLY, 401, self::REFUSED);

            return $this->secret->handle($request, $next);
        }

        $key = AiAccessKeys::resolve($request->header(AiAccessKeys::HEADER));

        abort_if($key === null, 401, self::REFUSED);

        $conversation = $request->route('conversation');

        abort_if($conversation !== null && (int) $conversation !== $key->conversation_id, 401, self::REFUSED);

        $request->attributes->set(self::ATTRIBUTE, $key);

        return $next($request);
    }
}
