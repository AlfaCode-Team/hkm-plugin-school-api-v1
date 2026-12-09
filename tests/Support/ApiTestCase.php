<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Tests\Support;

use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Response;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolApiV1\Domain\Session\LegacyJwt;

/**
 * Shared base: restores the environment the harness changed, and gives every
 * suite the same two assertions — the exact status, and the exact body bytes.
 *
 * `assertSame` on the encoded STRING, never `assertEquals` on the decoded array:
 * `assertEquals` ignores the difference between `1` and `"1"`, and for a frozen
 * wire format that difference is the whole job.
 */
abstract class ApiTestCase extends TestCase
{
    protected const SECRET = ModuleHarness::SECRET;

    protected function tearDown(): void
    {
        ModuleHarness::restoreEnvironment();
        parent::tearDown();
    }

    protected function nowUnix(): int
    {
        return (new \DateTimeImmutable(ModuleHarness::NOW, new \DateTimeZone('UTC')))->getTimestamp();
    }

    /** A token minted by the legacy's own algorithm, valid at the harness clock. */
    protected function token(string $sub, string $role, string $typ = 'access', int $ttl = 3600, array $extra = []): string
    {
        return LegacyJwt::encode(
            ['sub' => $sub, 'typ' => $typ, 'role' => $role] + $extra,
            $ttl,
            self::SECRET,
            $this->nowUnix(),
        );
    }

    protected function assertResponse(int $status, mixed $body, Response $response, string $why = ''): void
    {
        $label = $why !== '' ? "{$why}: " : '';

        $this->assertSame($status, $response->getStatusCode(), "{$label}status");
        $this->assertSame(ModuleHarness::encode($body), $response->getContent(), "{$label}body");
    }
}
