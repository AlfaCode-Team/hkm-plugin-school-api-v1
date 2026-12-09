<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Domain\Session;

/**
 * The HS256 token the deployed mobile clients already hold.
 *
 * Mirrors `api/_bootstrap.php` lines 139-179 (`jwt_encode()` / `jwt_decode()`)
 * and the base64url helpers above them, byte for byte in what it puts on the
 * wire. It has to: every access and refresh token in the field was minted by
 * that code, and a port that verifies them differently logs every phone out at
 * cutover. {@see \Plugins\SchoolApiV1\Tests\Integration\LegacyClaimsTest} reads
 * the legacy file and asserts the algorithm is still the one copied here.
 *
 * Deliberate differences from the legacy: NONE in the token format. The secret
 * is an argument, never a fallback literal (the legacy falls back to a
 * committed development secret when the environment variable is unset — see
 * PORT.md §3). The clock is an argument, so a test can pin it.
 *
 * Pure: no kernel import, no I/O. This class is in Domain/ and is swept by
 * GuardrailsTest.
 */
final class LegacyJwt
{
    /** `ELIMU_JWT_ISS` in api/_bootstrap.php:47. */
    public const ISSUER = 'elimu-api';

    /**
     * @param array<string, mixed> $claims
     */
    public static function encode(array $claims, int $ttlSeconds, string $secret, int $now): string
    {
        // api/_bootstrap.php:141-145 — the caller's claims first, then iss/iat/exp.
        $payload = array_merge($claims, [
            'iss' => self::ISSUER,
            'iat' => $now,
            'exp' => $now + $ttlSeconds,
        ]);

        $segments = [
            self::b64urlEncode((string) json_encode(['alg' => 'HS256', 'typ' => 'JWT'])),
            self::b64urlEncode((string) json_encode($payload, JSON_UNESCAPED_UNICODE)),
        ];

        $signing      = implode('.', $segments);
        $segments[]   = self::b64urlEncode(hash_hmac('sha256', $signing, $secret, true));

        return implode('.', $segments);
    }

    /**
     * The decoded payload, or null when the token is malformed, tampered with,
     * or expired. Mirrors api/_bootstrap.php:159-179 exactly, including the
     * fact that `iss`, `iat` and `nbf` are NOT checked.
     *
     * @return array<string, mixed>|null
     */
    public static function decode(string $token, string $secret, int $now): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }
        [$header, $body, $signature] = $parts;

        $expected = self::b64urlEncode(hash_hmac('sha256', "{$header}.{$body}", $secret, true));
        if (!hash_equals($expected, $signature)) {
            return null;
        }

        $payload = json_decode(self::b64urlDecode($body), true);
        if (!is_array($payload)) {
            return null;
        }
        if (isset($payload['exp']) && $now >= (int) $payload['exp']) {
            return null;
        }

        return $payload;
    }

    /** api/_bootstrap.php:124-126 */
    public static function b64urlEncode(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    /** api/_bootstrap.php:128-134 */
    public static function b64urlDecode(string $txt): string
    {
        $pad = strlen($txt) % 4;
        if ($pad > 0) {
            $txt .= str_repeat('=', 4 - $pad);
        }

        return base64_decode(strtr($txt, '-_', '+/')) ?: '';
    }
}
