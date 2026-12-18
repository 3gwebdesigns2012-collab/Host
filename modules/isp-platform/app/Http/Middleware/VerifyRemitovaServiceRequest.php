<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Authenticate server-to-server Remitova calls with a timestamped body-bound HMAC. */
final class VerifyRemitovaServiceRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('services.remitova.shared_secret');
        $timestamp = (string) $request->header('X-Remitova-Timestamp', '');
        $provided = (string) $request->header('X-Remitova-Signature', '');
        $body = $request->getContent();
        if (strlen($secret) < 32 || strlen($body) > 65536 || $request->getQueryString() !== null || ! ctype_digit($timestamp)
            || abs(now()->timestamp - (int) $timestamp) > 300
            || ! preg_match('/^[a-f0-9]{64}$/', $provided)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized service request.'], 401);
        }

        $path = '/api/internal/remitova/v1'.substr($request->getPathInfo(), strlen('/api/internal/remitova/v1'));
        $canonical = $timestamp."\n".strtoupper($request->method())."\n".$path."\n".(string) $request->header('Idempotency-Key', '')."\n".$body;
        $expected = hash_hmac('sha256', $canonical, $secret);
        if (! hash_equals($expected, $provided)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized service request.'], 401);
        }

        return $next($request);
    }
}
