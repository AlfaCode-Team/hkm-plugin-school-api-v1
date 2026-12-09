<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolApiV1\Domain\Session\LegacyJwt;

/**
 * The token every installed phone already holds. A port that verifies these
 * differently logs every phone out at cutover, so the algorithm is pinned twice:
 * against a verbatim copy of the legacy functions (below), and by LegacyClaimsTest,
 * which reads the legacy file and asserts the copy is still the legacy's.
 */
final class LegacyJwtTest extends TestCase
{
    private const SECRET = 'unit-secret';
    private const NOW    = 1794493200;

    /**
     * api/_bootstrap.php:139-156 `jwt_encode()`, copied with the clock argument
     * replaced (the legacy calls time()). Kept verbatim otherwise, on purpose.
     */
    private static function legacyEncode(array $claims, int $ttlSeconds, string $secret, int $now): string
    {
        $payload = array_merge($claims, [
            'iss' => 'elimu-api',
            'iat' => $now,
            'exp' => $now + $ttlSeconds,
        ]);

        $segments = [
            self::b64url_encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'])),
            self::b64url_encode(json_encode($payload, JSON_UNESCAPED_UNICODE)),
        ];
        $signing = implode('.', $segments);
        $sig = hash_hmac('sha256', $signing, $secret, true);
        $segments[] = self::b64url_encode($sig);

        return implode('.', $segments);
    }

    /** api/_bootstrap.php:124-126 */
    private static function b64url_encode(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    #[Test]
    public function the_port_mints_the_same_bytes_as_the_legacy_algorithm(): void
    {
        $claims = ['sub' => 'FAM-1', 'typ' => 'access', 'role' => 'family', 'name' => 'Léa Ünïcode', 'email' => 'a/b@x.test'];

        $this->assertSame(
            self::legacyEncode($claims, 3600, self::SECRET, self::NOW),
            LegacyJwt::encode($claims, 3600, self::SECRET, self::NOW),
        );
    }

    #[Test]
    public function a_token_the_legacy_minted_verifies_here(): void
    {
        $token = self::legacyEncode(['sub' => 'SCH-1', 'typ' => 'access', 'role' => 'admin'], 3600, self::SECRET, self::NOW);

        $payload = LegacyJwt::decode($token, self::SECRET, self::NOW + 10);

        $this->assertSame(['sub' => 'SCH-1', 'typ' => 'access', 'role' => 'admin', 'iss' => 'elimu-api', 'iat' => self::NOW, 'exp' => self::NOW + 3600], $payload);
    }

    #[Test]
    public function a_token_at_its_exact_expiry_instant_is_refused(): void
    {
        // `time() >= exp` in the legacy: the expiry instant itself is already dead.
        $token = LegacyJwt::encode(['sub' => 'x'], 60, self::SECRET, self::NOW);

        $this->assertNotNull(LegacyJwt::decode($token, self::SECRET, self::NOW + 59));
        $this->assertNull(LegacyJwt::decode($token, self::SECRET, self::NOW + 60));
    }

    #[Test]
    public function a_wrong_secret_is_refused(): void
    {
        $token = LegacyJwt::encode(['sub' => 'x'], 60, self::SECRET, self::NOW);

        $this->assertNull(LegacyJwt::decode($token, 'another-secret', self::NOW));
    }

    #[Test]
    public function a_tampered_payload_is_refused(): void
    {
        [$h, , $s] = explode('.', LegacyJwt::encode(['sub' => 'FAM-1', 'typ' => 'access'], 60, self::SECRET, self::NOW));
        $forged = LegacyJwt::b64urlEncode((string) json_encode(['sub' => 'SCH-1', 'typ' => 'access', 'exp' => self::NOW + 60]));

        $this->assertNull(LegacyJwt::decode("{$h}.{$forged}.{$s}", self::SECRET, self::NOW));
    }

    #[Test]
    public function a_token_with_the_wrong_number_of_segments_is_refused(): void
    {
        $this->assertNull(LegacyJwt::decode('a.b', self::SECRET, self::NOW));
        $this->assertNull(LegacyJwt::decode('a.b.c.d', self::SECRET, self::NOW));
    }

    #[Test]
    public function an_empty_secret_still_signs_but_the_guard_refuses_it_first(): void
    {
        // The guard, not this class, refuses an empty secret (LegacyGuard::decode).
        $token = LegacyJwt::encode(['sub' => 'x'], 60, '', self::NOW);

        $this->assertNotNull(LegacyJwt::decode($token, '', self::NOW));
    }

    #[Test]
    public function base64url_round_trips_with_and_without_padding(): void
    {
        foreach (['', 'a', 'ab', 'abc', 'abcd', "\xff\xfe\x00"] as $bin) {
            $this->assertSame($bin, LegacyJwt::b64urlDecode(LegacyJwt::b64urlEncode($bin)));
        }
    }
}
