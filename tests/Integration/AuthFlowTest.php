<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use Plugins\SchoolApiV1\Application\Contracts\FamilyRecords;
use Plugins\SchoolApiV1\Application\Contracts\LegacyAccounts;
use Plugins\SchoolApiV1\Application\Contracts\SchoolRecords;
use Plugins\SchoolApiV1\Application\Contracts\SchoolStatusGate;
use Plugins\SchoolApiV1\Infrastructure\Http\Controllers\AuthController;
use Plugins\SchoolApiV1\Infrastructure\Http\Controllers\ParentController;
use Plugins\SchoolApiV1\Infrastructure\Http\Controllers\StudentController;
use Plugins\SchoolApiV1\Tests\Support\ApiTestCase;
use Plugins\SchoolApiV1\Tests\Support\FakeLegacy;
use Plugins\SchoolApiV1\Tests\Support\ModuleHarness;
use Plugins\SchoolApiV1\Domain\Session\LegacyJwt;

/**
 * The token a phone holds, end to end: minted by the port, accepted by the port,
 * refused in each way the legacy refuses it. Driven through real controllers.
 */
final class AuthFlowTest extends ApiTestCase
{
    private function harness(?FakeLegacy $fake = null, string $secret = self::SECRET): ModuleHarness
    {
        $fake ??= new FakeLegacy();
        $ports = [];
        foreach ([LegacyAccounts::class, FamilyRecords::class, SchoolRecords::class, SchoolStatusGate::class] as $port) {
            $ports[$port] = $fake;
        }

        return new ModuleHarness($ports, secret: $secret);
    }

    #[Test]
    public function a_token_the_port_minted_at_sign_in_opens_a_bearer_endpoint(): void
    {
        $fake = new FakeLegacy();
        $fake->parentAccounts['p@example.test'] = ['password' => 'x', 'row' => [
            'family_id' => 'FAM-1', 'status' => 'active', 'parent_name' => 'P', 'parent_email' => 'p@example.test', 'school_id' => 'SCH-1', 'student_ids' => [],
        ]];
        $h = $this->harness($fake);

        $login = $h->call(AuthController::class, 'login', ModuleHarness::json('POST', '/api/auth/login.php', ['email' => 'p@example.test', 'password' => 'x']));
        $access = json_decode($login->getContent(), true, flags: JSON_THROW_ON_ERROR)['accessToken'];

        $children = $h->call(StudentController::class, 'children', ModuleHarness::request(
            'GET', '/api/student/children.php', [], [], '', ModuleHarness::bearerHeader($access),
        ));

        $this->assertSame(200, $children->getStatusCode());
        $this->assertSame('{"items":[]}', $children->getContent());
    }

    #[Test]
    public function a_forged_token_is_refused_with_invalid_token(): void
    {
        $h = $this->harness();

        $r = $h->call(ParentController::class, 'presence', ModuleHarness::request(
            'GET', '/api/presence/me.php', [], [], '', ModuleHarness::bearerHeader('a.b.c'),
        ));

        $this->assertResponse(401, ['error' => 'Session expirée ou invalide.', 'message' => 'Session expirée ou invalide.', 'code' => 'invalid_token'], $r);
    }

    #[Test]
    public function an_expired_token_is_refused(): void
    {
        $h = $this->harness();
        $expired = LegacyJwt::encode(['sub' => 'FAM-1', 'typ' => 'access', 'role' => 'family'], 60, self::SECRET, $this->nowUnix() - 3600);

        $r = $h->call(ParentController::class, 'presence', ModuleHarness::request(
            'GET', '/api/presence/me.php', [], [], '', ModuleHarness::bearerHeader($expired),
        ));

        $this->assertResponse(401, ['error' => 'Session expirée ou invalide.', 'message' => 'Session expirée ou invalide.', 'code' => 'invalid_token'], $r);
    }

    #[Test]
    public function a_refresh_token_presented_as_an_access_token_is_a_type_error(): void
    {
        $h = $this->harness();

        $r = $h->call(ParentController::class, 'presence', ModuleHarness::request(
            'GET', '/api/presence/me.php', [], [], '', ModuleHarness::bearerHeader($this->token('FAM-1', 'family', 'refresh', 2592000)),
        ));

        $this->assertResponse(401, ['error' => 'Type de jeton invalide.', 'message' => 'Type de jeton invalide.', 'code' => 'invalid_token_type'], $r);
    }

    #[Test]
    public function a_token_signed_with_another_secret_is_refused(): void
    {
        $h = $this->harness(secret: 'the-deployment-secret');

        $r = $h->call(ParentController::class, 'presence', ModuleHarness::request(
            'GET', '/api/presence/me.php', [], [], '', ModuleHarness::bearerHeader($this->token('FAM-1', 'family')),
        ));

        $this->assertResponse(401, ['error' => 'Session expirée ou invalide.', 'message' => 'Session expirée ou invalide.', 'code' => 'invalid_token'], $r);
    }

    #[Test]
    public function an_empty_secret_refuses_every_token(): void
    {
        // The boot refuses an empty required variable; this is the second refusal.
        $h = $this->harness(secret: '');

        $r = $h->call(ParentController::class, 'presence', ModuleHarness::request(
            'GET', '/api/presence/me.php', [], [], '', ModuleHarness::bearerHeader($this->token('FAM-1', 'family')),
        ));

        $this->assertResponse(401, ['error' => 'Session expirée ou invalide.', 'message' => 'Session expirée ou invalide.', 'code' => 'invalid_token'], $r);
    }
}
