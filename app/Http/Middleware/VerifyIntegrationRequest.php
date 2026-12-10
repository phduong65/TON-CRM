<?php

namespace App\Http\Middleware;

use App\Models\IntegrationClient;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Xác thực máy-với-máy cho /api/integrations/*: alias `integration.auth:<ability>`.
 * Thứ tự: key → token → timestamp (±300s) → chữ ký HMAC trên body thô → IP allowlist → ability.
 * KHÔNG dùng nonce cache: retry hợp lệ của n8n (cùng body/chữ ký) không được bị chặn;
 * chống replay dựa vào cửa sổ timestamp + idempotency (event_id) ở tầng nghiệp vụ.
 */
class VerifyIntegrationRequest
{
    public const MAX_SKEW_SECONDS = 300;

    public function handle(Request $request, Closure $next, ?string $ability = null): Response
    {
        $keyId = (string) $request->header('X-Integration-Key', '');
        $client = $keyId === ''
            ? null
            : IntegrationClient::query()->where('key_id', $keyId)->where('is_active', true)->first();

        if (! $client) {
            return $this->fail(401, 'invalid_token');
        }

        $bearer = (string) $request->bearerToken();
        if ($bearer === '' || ! hash_equals($client->token_hash, IntegrationClient::hashToken($bearer))) {
            return $this->fail(401, 'invalid_token');
        }

        $timestamp = (string) $request->header('X-Timestamp', '');
        if ($timestamp === '' || ! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > self::MAX_SKEW_SECONDS) {
            return $this->fail(401, 'stale_timestamp');
        }

        $signature = strtolower((string) $request->header('X-Signature', ''));
        $expected = hash_hmac('sha256', $timestamp . '.' . $request->getContent(), (string) $client->signing_secret);
        if ($signature === '' || ! hash_equals($expected, $signature)) {
            return $this->fail(401, 'invalid_signature');
        }

        $allowedIps = array_values(array_filter((array) $client->allowed_ips));
        if ($allowedIps !== [] && ! IpUtils::checkIp((string) $request->ip(), $allowedIps)) {
            return $this->fail(403, 'ip_not_allowed');
        }

        if ($ability !== null && ! $client->hasAbility($ability)) {
            return $this->fail(403, 'missing_ability');
        }

        $request->attributes->set('integration_client', $client);
        $client->forceFill(['last_used_at' => now()])->saveQuietly();

        return $next($request);
    }

    private function fail(int $status, string $error): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => $error], $status);
    }
}
