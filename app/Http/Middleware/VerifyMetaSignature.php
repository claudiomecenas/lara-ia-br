<?php

namespace App\Http\Middleware;

use App\Support\TenantSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The only proof of who calls the webhook of a company (RF-15 to RF-17): `X-Hub-Signature-256` has to be the
 * HMAC-SHA256 of the raw body, byte by byte as it arrived, made with the application secret of the company of the
 * host. Checked in constant time, before anything reads the content. A company with no application secret has no
 * webhook (404); a missing, malformed or wrong signature is refused with 401 and an empty body.
 */
class VerifyMetaSignature
{
    public const string HEADER = 'X-Hub-Signature-256';

    private const string FORMAT = '/^sha256=([0-9a-f]{64})$/i';

    /**
     * @param  Closure(Request): Response  $next
     *
     * @throws NotFoundHttpException
     */
    public function handle(Request $request, Closure $next): Response
    {
        $appSecret = TenantSettings::whatsappAppSecret();

        if ($appSecret === null) {
            abort(404);
        }

        $header = $request->headers->get(self::HEADER);

        if (! is_string($header) || preg_match(self::FORMAT, $header, $matches) !== 1) {
            return response('', 401);
        }

        $expected = hash_hmac('sha256', $request->getContent(), $appSecret);

        if (! hash_equals($expected, strtolower($matches[1]))) {
            return response('', 401);
        }

        return $next($request);
    }
}
