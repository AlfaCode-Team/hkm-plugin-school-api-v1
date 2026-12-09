<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Tests\Integration;

use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Request;
use PHPUnit\Framework\Attributes\Test;
use Plugins\SchoolApiV1\Application\Contracts\AdminRecords;
use Plugins\SchoolApiV1\Application\Contracts\BusRecords;
use Plugins\SchoolApiV1\Application\Contracts\DeviceRecords;
use Plugins\SchoolApiV1\Application\Contracts\FamilyNotifications;
use Plugins\SchoolApiV1\Application\Contracts\FamilyRecords;
use Plugins\SchoolApiV1\Application\Contracts\LegacyAccounts;
use Plugins\SchoolApiV1\Application\Contracts\ScanIntake;
use Plugins\SchoolApiV1\Application\Contracts\SchoolRecords;
use Plugins\SchoolApiV1\Application\Contracts\SchoolStatusGate;
use Plugins\SchoolApiV1\Application\Contracts\StockSignatures;
use Plugins\SchoolApiV1\Domain\Session\LegacyJwt;
use Plugins\SchoolApiV1\Infrastructure\Http\Controllers\AdminController;
use Plugins\SchoolApiV1\Infrastructure\Http\Controllers\AuthController;
use Plugins\SchoolApiV1\Infrastructure\Http\Controllers\DeviceController;
use Plugins\SchoolApiV1\Infrastructure\Http\Controllers\ParentController;
use Plugins\SchoolApiV1\Infrastructure\Http\Controllers\SessionController;
use Plugins\SchoolApiV1\Infrastructure\Http\Controllers\StudentController;
use Plugins\SchoolApiV1\Tests\Support\ApiTestCase;
use Plugins\SchoolApiV1\Tests\Support\FakeLegacy;
use Plugins\SchoolApiV1\Tests\Support\ModuleHarness;

/**
 * THE CENTREPIECE: one test per endpoint, asserting the exact status and the exact
 * body bytes that the legacy file produces.
 *
 * Every expected body here was written by reading the legacy source (the line
 * is cited in each docblock), NOT by copying this port's output. A test that
 * passes against the port's own output proves nothing; a test that passes
 * against the legacy's written shape proves the port matches it. LegacyClaimsTest
 * then checks that each cited line still says what the test says it says.
 *
 * The key order, the value types (`"1"` is not `1`), the status codes and the
 * message bytes are all asserted. `assertEquals` is never used on a body.
 */
final class WireFormatTest extends ApiTestCase
{
    // ── harness ──────────────────────────────────────────────────────────────

    /** @return array<class-string, object> the one fake under every narrow port name */
    private function ports(FakeLegacy $fake): array
    {
        return [
            LegacyAccounts::class       => $fake,
            FamilyNotifications::class  => $fake,
            FamilyRecords::class        => $fake,
            SchoolRecords::class        => $fake,
            AdminRecords::class         => $fake,
            DeviceRecords::class        => $fake,
            StockSignatures::class      => $fake,
            BusRecords::class           => $fake,
            SchoolStatusGate::class     => $fake,
            ScanIntake::class           => $fake,
        ];
    }

    private function harness(?FakeLegacy $fake = null, string $open = 'allow'): array
    {
        $fake ??= new FakeLegacy();
        $h = new ModuleHarness($this->ports($fake), open: $open);

        return [$h, $fake];
    }

    /** A student row with every column the legacy reads (student/_student_repo.php). */
    private function child(array $over = []): array
    {
        return array_merge([
            'student_uniqid'    => 'ST-1',
            'u_id'              => 'U-1',
            'full_name'         => 'Amina K',
            'class'             => '6A',
            'profile_pic'       => 'default.png',
            'school_id'         => 'SCH-1',
            'status'            => 'active',
            'created_at'        => '2026-09-01 08:00:00',
            'family_id'         => 'FAM-1',
            'class_level'       => '6e',
            'year_attended'     => '2026',
            'previous_school'   => '',
            'gender'            => 'F',
            'birth_date'        => '2014-03-05',
            'nationality'       => 'Congolaise',
            'student_location'  => 'Kinshasa',
            'phone'             => '+243810000000',
            'blood_type'        => 'O+',
            'illnesses'         => '',
            'allergies'         => '',
            'emergency_contact' => '',
        ], $over);
    }

    private function school(array $over = []): array
    {
        return array_merge([
            'school_id'     => 'SCH-1',
            'school_name'   => 'Lycée Test',
            'school_logo'   => null,
            'school_motto'  => 'Ut prosim',
            'status'        => 'active',
            'school_email'  => 'ecole@example.test',
            'school_phone'  => '+243990000000',
            'city'          => 'Kinshasa',
            'country'       => 'RDC',
            'school_type'   => 'Privée',
            'school_level'  => 'Secondaire',
            'owner_fullname' => 'Propriétaire',
            'admin_fullname' => 'Admin Test',
            'admin_email'   => 'admin@example.test',
            'created_at_iso' => '2026-08-01T00:00:00Z',
        ], $over);
    }

    private function family(array $over = []): array
    {
        return array_merge([
            'family_id'    => 'FAM-1',
            'status'       => 'active',
            'parent_name'  => 'Parent Test',
            'parent_email' => 'parent@example.test',
            'school_id'    => 'SCH-1',
            'parent_phone' => '+243810000001',
            'parent_address' => 'Gombe',
            'guardian_name' => '',
            'guardian_phone' => '',
            'guardian_email' => '',
            'guardian_address' => '',
        ], $over);
    }

    // ── E01 api_login.php ────────────────────────────────────────────────────

    /** api_login.php:26 require_method('POST'), api/_bootstrap.php:79-83 */
    #[Test]
    public function e01_api_login_refuses_get_with_the_legacy_405_envelope(): void
    {
        [$h] = $this->harness();

        $r = $h->call(AuthController::class, 'apiLogin', ModuleHarness::request('GET', '/api_login.php'));

        $this->assertResponse(405, [
            'error' => 'Méthode non autorisée.',
            'message' => 'Méthode non autorisée.',
            'code' => 'method_not_allowed',
        ], $r);
    }

    /** api_login.php:32-34 */
    #[Test]
    public function e01_api_login_missing_credentials_is_400(): void
    {
        [$h] = $this->harness();

        $r = $h->call(AuthController::class, 'apiLogin', ModuleHarness::json('POST', '/api_login.php', []));

        $this->assertResponse(400, [
            'error' => 'Identifiant et mot de passe requis.',
            'message' => 'Identifiant et mot de passe requis.',
            'code' => 'missing_credentials',
        ], $r);
    }

    /** api_login.php:150-152 — note: no full stop after "invalides" */
    #[Test]
    public function e01_api_login_wrong_credentials_is_401_with_no_full_stop(): void
    {
        [$h] = $this->harness();

        $r = $h->call(AuthController::class, 'apiLogin', ModuleHarness::json('POST', '/api_login.php', [
            'identifier' => 'nobody@example.test', 'password' => 'x',
        ]));

        $this->assertResponse(401, [
            'error' => 'Identifiants invalides',
            'message' => 'Identifiants invalides',
            'code' => 'invalid_credentials',
        ], $r);
    }

    /** api_login.php:100-105 */
    #[Test]
    public function e01_api_login_unknown_staff_role_is_403(): void
    {
        $fake = new FakeLegacy();
        $fake->staffAccounts['x@example.test'] = ['password' => 'p', 'result' => ['role' => 'unknown_staff']];
        [$h] = $this->harness($fake);

        $r = $h->call(AuthController::class, 'apiLogin', ModuleHarness::json('POST', '/api_login.php', [
            'identifier' => 'x@example.test', 'password' => 'p',
        ]));

        $this->assertResponse(403, [
            'error' => "Rôle du personnel non reconnu. Contactez l'administrateur.",
            'message' => "Rôle du personnel non reconnu. Contactez l'administrateur.",
            'code' => 'unknown_staff_role',
        ], $r);
    }

    /** api_login.php:168-187 — the success body, and the token string the legacy would mint */
    #[Test]
    public function e01_api_login_success_mints_the_legacy_token_shape(): void
    {
        $fake = new FakeLegacy();
        $fake->staffAccounts['Admin@Example.test'] = ['password' => 'p', 'result' => ['role' => 'admin', 'user_id' => 'SCH-1']];
        [$h] = $this->harness($fake);

        $r = $h->call(AuthController::class, 'apiLogin', ModuleHarness::json('POST', '/api_login.php', [
            'identifier' => 'Admin@Example.test', 'password' => 'p',
        ]));

        $access  = LegacyJwt::encode(['sub' => 'SCH-1', 'typ' => 'access', 'role' => 'admin'], 3600, self::SECRET, $this->nowUnix());
        $refresh = LegacyJwt::encode(['sub' => 'SCH-1', 'typ' => 'refresh', 'role' => 'admin'], 2592000, self::SECRET, $this->nowUnix());

        $this->assertResponse(200, [
            'accessToken' => $access,
            'refreshToken' => $refresh,
            'user' => ['id' => 'SCH-1', 'email_or_phone' => 'Admin@Example.test', 'role' => 'admin'],
        ], $r);
    }

    /** api/_bootstrap.php:259-288 + school_status_vocab.php — a suspended school's admin is refused before a token exists */
    #[Test]
    public function e01_api_login_suspended_school_is_403_school_disconnected(): void
    {
        $fake = new FakeLegacy();
        $fake->staffAccounts['admin@example.test'] = ['password' => 'p', 'result' => ['role' => 'admin', 'user_id' => 'SCH-1']];
        $fake->gateRows['SCH-1'] = $this->school(['status' => 'Deactivated']);
        [$h] = $this->harness($fake);

        $r = $h->call(AuthController::class, 'apiLogin', ModuleHarness::json('POST', '/api_login.php', [
            'identifier' => 'admin@example.test', 'password' => 'p',
        ]));

        $this->assertResponse(403, [
            'error' => 'school_disconnected',
            'code' => 'school_disconnected',
            'scope' => 'session',
            'message' => "L'accès de votre école à Elimu a été suspendu. Contactez l'administration Elimu.",
            'school' => [
                'name' => 'Lycée Test', 'code' => 'SCH-1', 'logo' => '', 'city' => 'Kinshasa',
                'country' => 'RDC', 'email' => 'ecole@example.test',
            ],
            'reference' => 'ELM-SCH1',
            'support' => [
                'email' => 'support@elimudrc.com',
                'email_alt' => 'elimudrc@gmail.com',
                'phone_cd' => '+243997179108',
                'phone_ug' => '+256703035070',
                'site' => 'https://elimudrc.com',
                'address' => 'Boulevard du 30 Juin, Kinshasa — République Démocratique du Congo',
                'hours' => 'Lundi – Vendredi, 08h00 – 17h00 (GMT+1)',
            ],
        ], $r);
    }

    // ── E02 api/api.php ──────────────────────────────────────────────────────

    /** api/api.php:15-25 — `fetchAll()` with the default FETCH_BOTH: the positional key AND the name */
    #[Test]
    public function e02_api_php_get_classes_returns_fetch_both_rows(): void
    {
        $fake = new FakeLegacy();
        $fake->classNamesList = ['6A', '6B'];
        [$h] = $this->harness($fake);

        $r = $h->call(DeviceController::class, 'dispatch', ModuleHarness::request('GET', '/api/api.php', ['action' => 'get_classes', 'school_id' => 'SCH-1']));

        $this->assertResponse(200, [[0 => '6A', 'classroom' => '6A'], [0 => '6B', 'classroom' => '6B']], $r);
    }

    /** api/api.php:29-54 — seven columns, each interleaved with its positional key, in SELECT order */
    #[Test]
    public function e02_api_php_get_students_returns_positional_and_named_columns(): void
    {
        $fake = new FakeLegacy();
        $fake->enrolled = [[
            'user_id' => 'ST-1', 'full_name' => 'Amina K', 'profile_pic' => 'p.png',
            'left_thumb' => 'L', 'right_thumb' => 'R', 'already_sent' => 0, 'machine_ip' => null,
        ]];
        [$h] = $this->harness($fake);

        $r = $h->call(DeviceController::class, 'dispatch', ModuleHarness::request('GET', '/api/api.php', ['action' => 'get_students', 'class' => '6A', 'school_id' => 'SCH-1'], [], '', ModuleHarness::bearerHeader($this->token('SCH-1', 'admin'))));

        $this->assertResponse(200, [[
            0 => 'ST-1', 'user_id' => 'ST-1',
            1 => 'Amina K', 'full_name' => 'Amina K',
            2 => 'p.png', 'profile_pic' => 'p.png',
            3 => 'L', 'left_thumb' => 'L',
            4 => 'R', 'right_thumb' => 'R',
            5 => 0, 'already_sent' => 0,
            6 => null, 'machine_ip' => null,
        ]], $r);
    }

    /** api/api.php:57-75 — the JSON body, whatever the method */
    #[Test]
    public function e02_api_php_mark_synced_without_its_data_is_refused(): void
    {
        [$h] = $this->harness();

        $r = $h->call(DeviceController::class, 'dispatch', ModuleHarness::request('POST', '/api/api.php', ['action' => 'mark_synced'], [], (string) json_encode(['ip' => '10.0.0.1']), ['Content-Type' => 'application/json']));

        $this->assertResponse(200, ['error' => 'Missing data for sync update'], $r);
    }

    /** api/api.php:57-89 — success returns `updated_count`, an integer */
    #[Test]
    public function e02_api_php_mark_synced_success_counts_rows(): void
    {
        [$h, $fake] = $this->harness();

        $r = $h->call(DeviceController::class, 'dispatch', ModuleHarness::request(
            'POST', '/api/api.php', ['action' => 'mark_synced'], [],
            (string) json_encode(['ip' => '10.0.0.1', 'school_id' => 'SCH-1', 'user_ids' => ['A', 'B']]),
            ['Content-Type' => 'application/json'],
        ));

        $this->assertResponse(200, ['success' => true, 'updated_count' => 2], $r);
    }

    /** api/api.php:92-108 */
    #[Test]
    public function e02_api_php_staff_without_school_is_refused(): void
    {
        [$h] = $this->harness();

        $r = $h->call(DeviceController::class, 'dispatch', ModuleHarness::request('GET', '/api/api.php', ['action' => 'get_teachers_staff'], [], '', ModuleHarness::bearerHeader($this->token('SCH-1', 'admin'))));

        // An admin asking for no school is refused: the school id is not the caller's (D-15).
        // The legacy's 'school_id required' answer is no longer reachable for any caller.
        $this->assertResponse(403, ['error' => 'Réservé à l’administration de l’école.', 'message' => 'Réservé à l’administration de l’école.', 'code' => 'forbidden'], $r);
    }

    /** api/api.php:136 */
    #[Test]
    public function e02_api_php_unknown_action_is_invalid(): void
    {
        [$h] = $this->harness();

        $r = $h->call(DeviceController::class, 'dispatch', ModuleHarness::request('GET', '/api/api.php', ['action' => 'nope']));

        $this->assertResponse(200, ['error' => 'Invalid action'], $r);
    }

    // ── E03 api/auth/login.php ───────────────────────────────────────────────

    /** api/auth/login.php:22 and :32-34 */
    #[Test]
    public function e03_parent_login_missing_fields_is_400(): void
    {
        [$h] = $this->harness();

        $r = $h->call(AuthController::class, 'login', ModuleHarness::json('POST', '/api/auth/login.php', ['email' => 'p@example.test']));

        $this->assertResponse(400, [
            'error' => 'Email et mot de passe requis.',
            'message' => 'Email et mot de passe requis.',
            'code' => 'missing_credentials',
        ], $r);
    }

    /** api/auth/login.php:87-89 */
    #[Test]
    public function e03_parent_login_wrong_password_is_401(): void
    {
        [$h] = $this->harness();

        $r = $h->call(AuthController::class, 'login', ModuleHarness::json('POST', '/api/auth/login.php', ['email' => 'p@example.test', 'password' => 'x']));

        $this->assertResponse(401, [
            'error' => 'Email ou mot de passe incorrect.',
            'message' => 'Email ou mot de passe incorrect.',
            'code' => 'invalid_credentials',
        ], $r);
    }

    /** api/auth/login.php:91-93 — a disactivated account, with the right password */
    #[Test]
    public function e03_parent_login_disactivated_account_is_401(): void
    {
        $fake = new FakeLegacy();
        $fake->parentAccounts['p@example.test'] = ['password' => 'x', 'row' => $this->family(['status' => 'disactivated', 'family_id' => 'FAM-9', 'student_ids' => []])];
        [$h] = $this->harness($fake);

        $r = $h->call(AuthController::class, 'login', ModuleHarness::json('POST', '/api/auth/login.php', ['email' => 'p@example.test', 'password' => 'x']));

        $this->assertResponse(401, [
            'error' => 'Ce compte est désactivé. Contactez votre école.',
            'message' => 'Ce compte est désactivé. Contactez votre école.',
            'code' => 'account_disactivated',
        ], $r);
    }

    /** api/auth/login.php:155-168 — `expiresIn`, `expiresAt`, and the `user` block in legacy order */
    #[Test]
    public function e03_parent_login_success_shape_and_claims(): void
    {
        $fake = new FakeLegacy();
        $fake->parentAccounts['p@example.test'] = ['password' => 'x', 'row' => $this->family(['family_id' => 'FAM-1', 'student_ids' => ['ST-1', 'ST-2']])];
        [$h] = $this->harness($fake);

        $r = $h->call(AuthController::class, 'login', ModuleHarness::json('POST', '/api/auth/login.php', ['email' => 'p@example.test', 'password' => 'x']));

        $access = LegacyJwt::encode([
            'sub' => 'FAM-1', 'typ' => 'access', 'role' => 'family',
            'school_id' => 'SCH-1', 'name' => 'Parent Test', 'email' => 'parent@example.test',
        ], 3600, self::SECRET, $this->nowUnix());
        $refresh = LegacyJwt::encode(['sub' => 'FAM-1', 'typ' => 'refresh', 'role' => 'family'], 2592000, self::SECRET, $this->nowUnix());

        $this->assertResponse(200, [
            'accessToken' => $access,
            'refreshToken' => $refresh,
            'expiresIn' => 3600,
            'expiresAt' => $this->nowUnix() + 3600,
            'user' => [
                'id' => 'FAM-1',
                'role' => 'family',
                'fullName' => 'Parent Test',
                'email' => 'parent@example.test',
                'schoolId' => 'SCH-1',
                'studentIds' => ['ST-1', 'ST-2'],
            ],
        ], $r);
    }

    // ── E04 api/auth/logout.php ──────────────────────────────────────────────

    /** api/auth/logout.php:23 require_method('POST') runs before require_auth() */
    #[Test]
    public function e04_logout_refuses_get_before_checking_the_token(): void
    {
        [$h] = $this->harness();

        $r = $h->call(AuthController::class, 'logout', ModuleHarness::request('GET', '/api/auth/logout.php'));

        $this->assertResponse(405, [
            'error' => 'Méthode non autorisée.', 'message' => 'Méthode non autorisée.', 'code' => 'method_not_allowed',
        ], $r);
    }

    /** api/_bootstrap.php:210-217 */
    #[Test]
    public function e04_logout_without_a_token_is_401_missing_token(): void
    {
        [$h] = $this->harness();

        $r = $h->call(AuthController::class, 'logout', ModuleHarness::request('POST', '/api/auth/logout.php'));

        $this->assertResponse(401, [
            'error' => 'Jeton d’autorisation manquant.', 'message' => 'Jeton d’autorisation manquant.', 'code' => 'missing_token',
        ], $r);
    }

    /** api/auth/logout.php:54 */
    #[Test]
    public function e04_logout_with_a_token_answers_success(): void
    {
        [$h, $fake] = $this->harness();

        $r = $h->call(AuthController::class, 'logout', ModuleHarness::request(
            'POST', '/api/auth/logout.php', [], [], '', ModuleHarness::bearerHeader($this->token('FAM-1', 'family')),
        ));

        $this->assertResponse(200, ['success' => true], $r);
        $this->assertSame([['clearDeviceToken', ['familyId' => 'FAM-1']]], $fake->writes());
    }

    /** a write the port cannot make answers the legacy's own 500 envelope, not success */
    #[Test]
    public function e04_logout_when_the_token_cannot_be_cleared_is_500(): void
    {
        $fake = new FakeLegacy();
        $fake->unavailableWrites = ['clearDeviceToken'];
        [$h] = $this->harness($fake);

        $r = $h->call(AuthController::class, 'logout', ModuleHarness::request(
            'POST', '/api/auth/logout.php', [], [], '', ModuleHarness::bearerHeader($this->token('FAM-1', 'family')),
        ));

        $this->assertResponse(500, [
            'error' => 'Erreur interne du serveur.', 'message' => 'Erreur interne du serveur.', 'code' => 'internal_error',
        ], $r);
    }

    // ── E05 api/auth/refresh.php ─────────────────────────────────────────────

    /** api/auth/refresh.php:27-29 */
    #[Test]
    public function e05_refresh_without_a_token_is_400(): void
    {
        [$h] = $this->harness();

        $r = $h->call(AuthController::class, 'refresh', ModuleHarness::json('POST', '/api/auth/refresh.php', []));

        $this->assertResponse(400, [
            'error' => 'Jeton de rafraîchissement manquant.',
            'message' => 'Jeton de rafraîchissement manquant.',
            'code' => 'missing_refresh_token',
        ], $r);
    }

    /** api/auth/refresh.php:33-35 */
    #[Test]
    public function e05_refresh_with_a_forged_token_is_401(): void
    {
        [$h] = $this->harness();

        $r = $h->call(AuthController::class, 'refresh', ModuleHarness::json('POST', '/api/auth/refresh.php', ['refreshToken' => 'a.b.c']));

        $this->assertResponse(401, [
            'error' => 'Session expirée ou invalide.',
            'message' => 'Session expirée ou invalide.',
            'code' => 'invalid_refresh_token',
        ], $r);
    }

    /** api/auth/refresh.php:36-38 — an ACCESS token presented as a refresh token */
    #[Test]
    public function e05_refresh_with_an_access_token_is_401_invalid_token_type(): void
    {
        [$h] = $this->harness();

        $r = $h->call(AuthController::class, 'refresh', ModuleHarness::json('POST', '/api/auth/refresh.php', [
            'refreshToken' => $this->token('FAM-1', 'family', 'access'),
        ]));

        $this->assertResponse(401, [
            'error' => 'Type de jeton invalide.', 'message' => 'Type de jeton invalide.', 'code' => 'invalid_token_type',
        ], $r);
    }

    /** api/auth/refresh.php:73-75 — a parent whose row no longer exists */
    #[Test]
    public function e05_refresh_for_a_parent_with_no_row_is_401_account_not_found(): void
    {
        [$h] = $this->harness();

        $r = $h->call(AuthController::class, 'refresh', ModuleHarness::json('POST', '/api/auth/refresh.php', [
            'refreshToken' => $this->token('FAM-1', 'family', 'refresh', 2592000),
        ]));

        $this->assertResponse(401, [
            'error' => 'Compte introuvable.', 'message' => 'Compte introuvable.', 'code' => 'account_not_found',
        ], $r);
    }

    /** api/auth/refresh.php:95-100 — a parent's access claims carry school, name and email */
    #[Test]
    public function e05_refresh_for_a_parent_reissues_with_current_claims(): void
    {
        $fake = new FakeLegacy();
        $fake->families['FAM-1'] = $this->family();
        [$h] = $this->harness($fake);

        $r = $h->call(AuthController::class, 'refresh', ModuleHarness::json('POST', '/api/auth/refresh.php', [
            'refresh_token' => $this->token('FAM-1', 'family', 'refresh', 2592000),
        ]));

        $access = LegacyJwt::encode([
            'sub' => 'FAM-1', 'typ' => 'access', 'role' => 'family',
            'school_id' => 'SCH-1', 'name' => 'Parent Test', 'email' => 'parent@example.test',
        ], 3600, self::SECRET, $this->nowUnix());
        $refresh = LegacyJwt::encode(['sub' => 'FAM-1', 'typ' => 'refresh', 'role' => 'family'], 2592000, self::SECRET, $this->nowUnix());

        $this->assertResponse(200, [
            'accessToken' => $access,
            'refreshToken' => $refresh,
            'expiresIn' => 3600,
            'expiresAt' => $this->nowUnix() + 3600,
        ], $r);
    }

    // ── E06-E11 the school-admin app ─────────────────────────────────────────

    /** api/admin/dashboard.php:14 require_method('GET') runs before admin_school() */
    #[Test]
    public function e06_dashboard_refuses_post_before_the_token(): void
    {
        [$h] = $this->harness();

        $r = $h->call(AdminController::class, 'dashboard', ModuleHarness::request('POST', '/api/admin/dashboard.php'));

        $this->assertResponse(405, [
            'error' => 'Méthode non autorisée.', 'message' => 'Méthode non autorisée.', 'code' => 'method_not_allowed',
        ], $r);
    }

    /** api/admin/_admin.php:23-25 */
    #[Test]
    public function e06_dashboard_for_a_parent_is_403_forbidden(): void
    {
        [$h] = $this->harness();

        $r = $h->call(AdminController::class, 'dashboard', ModuleHarness::request(
            'GET', '/api/admin/dashboard.php', [], [], '', ModuleHarness::bearerHeader($this->token('FAM-1', 'family')),
        ));

        $this->assertResponse(403, [
            'error' => 'Réservé à l’administration de l’école.',
            'message' => 'Réservé à l’administration de l’école.',
            'code' => 'forbidden',
        ], $r);
    }

    /** api/admin/dashboard.php:72-94 — the exact key order, the `rate` block and the logo URLs */
    #[Test]
    public function e06_dashboard_for_the_admin_is_the_legacy_shape(): void
    {
        $fake = new FakeLegacy();
        $fake->schools['SCH-1'] = $this->school(['school_logo' => 'logo.png']);
        $fake->dashboard = ['students' => 3, 'teachers' => 2, 'staff' => 1, 'parents' => 4, 'documents' => 5, 'classes' => 6, 'pendingExpenses' => 7];
        $fake->rate = ['jour' => '2026-11-12', 'defini' => true, 'rates' => ['CDF' => 2800, 'UGX' => 3700], 'par' => 'Admin', 'source' => 'manuel'];
        $fake->unseen = 9;
        [$h] = $this->harness($fake);

        $r = $h->call(AdminController::class, 'dashboard', ModuleHarness::request(
            'GET', '/api/admin/dashboard.php', [], [], '', ModuleHarness::bearerHeader($this->token('SCH-1', 'admin')),
        ));

        $this->assertResponse(200, [
            'school' => [
                'id' => 'SCH-1', 'name' => 'Lycée Test', 'type' => 'Privée', 'level' => 'Secondaire',
                'email' => 'ecole@example.test', 'phone' => '+243990000000', 'city' => 'Kinshasa', 'country' => 'RDC',
                'owner' => 'Propriétaire', 'admin' => 'Admin Test', 'adminEmail' => 'admin@example.test',
                'status' => 'active', 'since' => '2026-08-01T00:00:00Z',
                'logo' => 'http://localhost/assets/uploads/logo/Mini/logo.png',
                'logoFull' => 'http://localhost/assets/uploads/logo/logo.png',
            ],
            'cards' => ['students' => 3, 'teachers' => 2, 'staff' => 1, 'parents' => 4, 'documents' => 5, 'classes' => 6],
            'rate' => ['date' => '2026-11-12', 'set' => true, 'CDF' => 2800.0, 'UGX' => 3700.0, 'setBy' => 'Admin', 'source' => 'manuel'],
            'unseen' => 9,
            'pendingExpenses' => 7,
        ], $r);
    }

    /** api/admin/device.php:13-21 — the method check, then admin_school(), then the token */
    #[Test]
    public function e07_admin_device_missing_token_is_400(): void
    {
        [$h] = $this->harness();

        $r = $h->call(AdminController::class, 'device', ModuleHarness::json('POST', '/api/admin/device.php', [], ['Authorization' => 'Bearer ' . $this->token('SCH-1', 'admin')]));

        $this->assertResponse(400, [
            'error' => 'Jeton d’appareil manquant.', 'message' => 'Jeton d’appareil manquant.', 'code' => 'missing_token',
        ], $r);
    }

    /** api/admin/device.php:36-38 — success is `{success: true}` for a register and an unregister alike */
    #[Test]
    public function e07_admin_device_register_and_unregister_both_answer_success(): void
    {
        [$h, $fake] = $this->harness();
        $auth = ModuleHarness::bearerHeader($this->token('SCH-1', 'admin'));

        $register = $h->call(AdminController::class, 'device', ModuleHarness::request(
            'POST', '/api/admin/device.php', [], [], (string) json_encode(['token' => 'FCM-1', 'platform' => 'IOS']), $auth + ['Content-Type' => 'application/json'],
        ));
        $unregister = $h->call(AdminController::class, 'device', ModuleHarness::request(
            'POST', '/api/admin/device.php', [], [], (string) json_encode(['token' => 'FCM-1', 'action' => 'unregister']), $auth + ['Content-Type' => 'application/json'],
        ));

        $this->assertResponse(200, ['success' => true], $register, 'register');
        $this->assertResponse(200, ['success' => true], $unregister, 'unregister');
        $this->assertSame(
            [['registerDevice', ['schoolId' => 'SCH-1', 'token' => 'FCM-1', 'platform' => 'ios']],
             ['unregisterDevice', ['schoolId' => 'SCH-1', 'token' => 'FCM-1']]],
            $fake->writes(),
        );
    }

    /** api/admin/events.php:20-49 — the validation messages and their order */
    #[Test]
    public function e08_admin_events_create_without_a_title_is_400(): void
    {
        [$h] = $this->harness();

        $r = $h->call(AdminController::class, 'events', ModuleHarness::request(
            'POST', '/api/admin/events.php', ['action' => 'create'], [], (string) json_encode(['start_date' => '2026-11-20']),
            ModuleHarness::bearerHeader($this->token('SCH-1', 'admin')),
        ));

        $this->assertResponse(400, [
            'error' => 'Veuillez saisir au minimum la date et le titre.',
            'message' => 'Veuillez saisir au minimum la date et le titre.',
            'code' => 'invalid',
        ], $r);
    }

    /** api/admin/events.php:45-47 */
    #[Test]
    public function e08_admin_events_end_before_start_is_400(): void
    {
        [$h] = $this->harness();

        $r = $h->call(AdminController::class, 'events', ModuleHarness::request(
            'POST', '/api/admin/events.php', ['action' => 'create'], [],
            (string) json_encode(['title' => 'Rentrée', 'start_date' => '2026-11-20', 'end_date' => '2026-11-10']),
            ModuleHarness::bearerHeader($this->token('SCH-1', 'admin')),
        ));

        $this->assertResponse(400, [
            'error' => 'La date de fin précède la date de début.',
            'message' => 'La date de fin précède la date de début.',
            'code' => 'invalid',
        ], $r);
    }

    /** api/admin/events.php:57-69 — the month view and its `ok` flag */
    #[Test]
    public function e08_admin_events_month_lists_the_events(): void
    {
        $fake = new FakeLegacy();
        $fake->events = [[
            'id' => 1, 'title' => 'Rentrée', 'description' => null, 'start_date' => '2026-11-02', 'start_time' => null,
            'end_date' => null, 'end_time' => null, 'location' => null, 'audience' => 'tous', 'category' => 'general',
        ]];
        [$h] = $this->harness($fake);

        $r = $h->call(AdminController::class, 'events', ModuleHarness::request(
            'GET', '/api/admin/events.php', ['action' => 'month', 'year' => '2026', 'month' => '11'], [],
            '', ModuleHarness::bearerHeader($this->token('SCH-1', 'admin')),
        ));

        $this->assertResponse(200, ['ok' => true, 'events' => [[
            'id' => 1, 'title' => 'Rentrée', 'description' => null, 'start_date' => '2026-11-02', 'start_time' => null,
            'end_date' => null, 'end_time' => null, 'location' => null, 'audience' => 'tous', 'category' => 'general',
        ]]], $r);
        $this->assertSame([['eventsBetween', ['from' => '2026-11-01', 'to' => '2026-11-30']]], array_values(array_filter($fake->calls, static fn (array $c): bool => $c[0] === 'eventsBetween')));
    }

    /** api/admin/events.php:85-91 */
    #[Test]
    public function e08_admin_events_create_returns_the_new_id(): void
    {
        $fake = new FakeLegacy();
        $fake->nextEventId = 42;
        [$h] = $this->harness($fake);

        $r = $h->call(AdminController::class, 'events', ModuleHarness::request(
            'POST', '/api/admin/events.php', ['action' => 'create'], [],
            (string) json_encode(['title' => 'Rentrée', 'start_date' => '2026-11-20', 'audience' => 'parents', 'category' => 'nope']),
            ModuleHarness::bearerHeader($this->token('SCH-1', 'admin')),
        ));

        $this->assertResponse(200, ['ok' => true, 'message' => 'Événement ajouté.', 'id' => 42], $r);
        $saved = $fake->writes()[0][1]['fields'];
        $this->assertSame('parents', $saved['audience']);
        $this->assertSame('general', $saved['category'], 'an unknown category falls back to general');
    }

    /** api/admin/events.php:97-99 — an update of an event that does not exist */
    #[Test]
    public function e08_admin_events_update_of_a_missing_event_is_404(): void
    {
        $fake = new FakeLegacy();
        $fake->eventExists = false;
        [$h] = $this->harness($fake);

        $r = $h->call(AdminController::class, 'events', ModuleHarness::request(
            'POST', '/api/admin/events.php', ['action' => 'update', 'id' => '7'], [],
            (string) json_encode(['title' => 'Rentrée', 'start_date' => '2026-11-20']),
            ModuleHarness::bearerHeader($this->token('SCH-1', 'admin')),
        ));

        $this->assertResponse(404, [
            'error' => 'Événement introuvable.', 'message' => 'Événement introuvable.', 'code' => 'not_found',
        ], $r);
    }

    /** api/admin/events.php:82 and :116 — a GET that is not month or upcoming */
    #[Test]
    public function e08_admin_events_unknown_action_is_400(): void
    {
        [$h] = $this->harness();

        $r = $h->call(AdminController::class, 'events', ModuleHarness::request(
            'GET', '/api/admin/events.php', ['action' => 'create'], [], '', ModuleHarness::bearerHeader($this->token('SCH-1', 'admin')),
        ));

        $this->assertResponse(400, [
            'error' => 'Action inconnue.', 'message' => 'Action inconnue.', 'code' => 'unknown_action',
        ], $r);
    }

    /** api/admin/events.php:94-106 — a delete that removed nothing */
    #[Test]
    public function e08_admin_events_delete_success_and_missing(): void
    {
        $fake = new FakeLegacy();
        [$h] = $this->harness($fake);
        $auth = ModuleHarness::bearerHeader($this->token('SCH-1', 'admin'));

        $ok = $h->call(AdminController::class, 'events', ModuleHarness::request('POST', '/api/admin/events.php', ['action' => 'delete', 'id' => '3'], [], '', $auth));
        $this->assertResponse(200, ['ok' => true, 'message' => 'Événement supprimé.'], $ok, 'delete');

        $fake->eventExists = false;
        $gone = $h->call(AdminController::class, 'events', ModuleHarness::request('POST', '/api/admin/events.php', ['action' => 'delete', 'id' => '3'], [], '', $auth));
        $this->assertResponse(404, ['error' => 'Événement introuvable.', 'message' => 'Événement introuvable.', 'code' => 'not_found'], $gone, 'missing');
    }

    /** api/admin/notifications.php:14-34 and :53-68 — the history, mapped */
    #[Test]
    public function e09_admin_notifications_list_is_the_legacy_shape(): void
    {
        $fake = new FakeLegacy();
        $fake->adminNotifications = ['total' => 1, 'unseen' => 1, 'rows' => [[
            'id' => 5, 'category' => 'payments', 'title' => 'Paiement', 'body' => null,
            'data' => '{"ref":"R1"}', 'is_seen' => 0, 'created_ts' => 1794493200,
        ]]];
        [$h] = $this->harness($fake);

        $r = $h->call(AdminController::class, 'notifications', ModuleHarness::request(
            'GET', '/api/admin/notifications.php', ['page' => '1', 'pageSize' => '10'], [], '', ModuleHarness::bearerHeader($this->token('SCH-1', 'admin')),
        ));

        $this->assertResponse(200, [
            'items' => [[
                'id' => '5', 'category' => 'payments', 'title' => 'Paiement', 'body' => '',
                'data' => ['ref' => 'R1'], 'is_seen' => false, 'created_at' => gmdate('c', 1794493200),
            ]],
            'page' => 1, 'pageSize' => 10, 'total' => 1, 'unseen' => 1,
        ], $r);
    }

    /** api/admin/notifications.php:21-33 — an unknown action */
    #[Test]
    public function e09_admin_notifications_unknown_action_is_400_bad_action(): void
    {
        [$h] = $this->harness();

        $r = $h->call(AdminController::class, 'notifications', ModuleHarness::json('POST', '/api/admin/notifications.php', ['action' => 'nope'], ['Authorization' => 'Bearer ' . $this->token('SCH-1', 'admin')]));

        $this->assertResponse(400, ['error' => 'Action inconnue.', 'message' => 'Action inconnue.', 'code' => 'bad_action'], $r);
    }

    /** api/admin/notifications.php:21-33 — `seen_all` answers success */
    #[Test]
    public function e09_admin_notifications_seen_all_answers_success(): void
    {
        [$h, $fake] = $this->harness();

        $r = $h->call(AdminController::class, 'notifications', ModuleHarness::request(
            'POST', '/api/admin/notifications.php', [], [], (string) json_encode(['action' => 'seen_all']),
            ModuleHarness::bearerHeader($this->token('SCH-1', 'admin')),
        ));

        $this->assertResponse(200, ['success' => true], $r);
        $this->assertSame([['markNotificationsSeen', ['schoolId' => 'SCH-1', 'ids' => null]]], $fake->writes());
    }

    /** api/admin/prefs.php:20-21 and :46-53 — the categories, in the legacy order, and the default prefs */
    #[Test]
    public function e10_admin_prefs_get_lists_the_categories_and_defaults(): void
    {
        [$h] = $this->harness();

        $r = $h->call(AdminController::class, 'prefs', ModuleHarness::request('GET', '/api/admin/prefs.php', [], [], '', ModuleHarness::bearerHeader($this->token('SCH-1', 'admin'))));

        $categories = [
            ['key' => 'payments', 'label' => 'Paiements'],
            ['key' => 'expenses', 'label' => 'Dépenses & réquisitions'],
            ['key' => 'salaries', 'label' => 'Salaires'],
            ['key' => 'delays', 'label' => 'Délais de paiement'],
            ['key' => 'exemptions', 'label' => 'Exonérations & frais individuels'],
            ['key' => 'rate', 'label' => 'Taux du jour'],
            ['key' => 'settings', 'label' => 'Paramètres comptables'],
            ['key' => 'trash', 'label' => 'Corbeille'],
            ['key' => 'registrations', 'label' => 'Inscriptions (élèves, enseignants, personnel)'],
            ['key' => 'attendance', 'label' => 'Présences (chaque pointage)'],
            ['key' => 'messages', 'label' => 'Messages'],
            ['key' => 'publications', 'label' => 'Publications à approuver'],
            ['key' => 'discipline', 'label' => 'Discipline & comptes'],
            ['key' => 'documents', 'label' => 'Courrier'],
            ['key' => 'visitors', 'label' => 'Visiteurs & récupérations'],
            ['key' => 'stock', 'label' => 'Intendance'],
        ];

        $this->assertResponse(200, [
            'categories' => $categories,
            'prefs' => ['muted' => [], 'silent' => [], 'sound' => true],
        ], $r);
    }

    /** api/admin/prefs.php:27-43 — the saved prefs are normalised, and `sound` is a bool */
    #[Test]
    public function e10_admin_prefs_post_normalises_the_lists(): void
    {
        [$h, $fake] = $this->harness();

        $r = $h->call(AdminController::class, 'prefs', ModuleHarness::request(
            'POST', '/api/admin/prefs.php', [], [], (string) json_encode([
                'token' => 'FCM-1', 'muted' => ['attendance', 'bogus'], 'silent' => ['payments'], 'sound' => 0,
            ]), ModuleHarness::bearerHeader($this->token('SCH-1', 'admin')),
        ));

        $this->assertResponse(200, [
            'success' => true,
            'prefs' => ['muted' => ['attendance'], 'silent' => ['payments'], 'sound' => false],
        ], $r);
    }

    /** api/admin/presence_week.php:20 require_method('GET') */
    #[Test]
    public function e11_presence_week_refuses_post(): void
    {
        [$h] = $this->harness();

        $r = $h->call(AdminController::class, 'presenceWeek', ModuleHarness::request('POST', '/api/admin/presence_week.php'));

        $this->assertResponse(405, [
            'error' => 'Méthode non autorisée.', 'message' => 'Méthode non autorisée.', 'code' => 'method_not_allowed',
        ], $r);
    }

    /** api/admin/presence_week.php:99-104 — the empty week: zero students, every day present 0 */
    #[Test]
    public function e11_presence_week_for_an_empty_school_is_zero_everywhere(): void
    {
        [$h] = $this->harness();

        $r = $h->call(AdminController::class, 'presenceWeek', ModuleHarness::request(
            'GET', '/api/admin/presence_week.php', ['week' => '0'], [], '', ModuleHarness::bearerHeader($this->token('SCH-1', 'admin')),
        ));

        $this->assertSame(200, $r->getStatusCode());
        $body = json_decode($r->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(['offset', 'start', 'end'], array_keys($body['week']));
        $this->assertSame(0, $body['total']);
        $this->assertCount(7, $body['days']);
        $this->assertSame(
            ['date', 'label', 'present', 'late', 'presentPct', 'latePct', 'onTimePct', 'future'],
            array_keys($body['days'][0]),
        );
        $this->assertSame(['L', 'M', 'M', 'J', 'V', 'S', 'D'], array_column($body['days'], 'label'));
        // The week is computed on the server clock, so today may or may not fall in it.
        // When it does, the empty school has none absent-from-zero: absent = 0 - 0.
        if ($body['today'] !== null) {
            $this->assertSame(['date', 'present', 'late', 'absent', 'pct'], array_keys($body['today']));
            $this->assertSame(0, $body['today']['absent']);
        }
    }

    // ── E12 api/bus_scan.php ─────────────────────────────────────────────────

    /** api/bus_scan.php:32-39 — POST is refused with its own reason */
    #[Test]
    public function e12_bus_scan_post_is_refused_read_only(): void
    {
        [$h] = $this->harness();

        $r = $h->call(StudentController::class, 'busScan', ModuleHarness::request('POST', '/api/bus_scan.php', [], [], '', ModuleHarness::bearerHeader($this->token('FAM-1', 'family'))));

        $this->assertResponse(405, [
            'error' => "Le pointage du bus est fait par le chauffeur, depuis son terminal. Cette adresse permet seulement de consulter l'état de votre enfant.",
            'message' => "Le pointage du bus est fait par le chauffeur, depuis son terminal. Cette adresse permet seulement de consulter l'état de votre enfant.",
            'code' => 'read_only',
        ], $r);
    }

    /** api/bus_scan.php:44-47 */
    #[Test]
    public function e12_bus_scan_without_a_child_is_400(): void
    {
        [$h] = $this->harness();

        $r = $h->call(StudentController::class, 'busScan', ModuleHarness::request('GET', '/api/bus_scan.php', [], [], '', ModuleHarness::bearerHeader($this->token('FAM-1', 'family'))));

        $this->assertResponse(400, [
            'error' => 'Identifiant élève manquant.', 'message' => 'Identifiant élève manquant.', 'code' => 'missing_student_id',
        ], $r);
    }

    /** api/bus_scan.php:73-80 — a child not on any route: the legacy's NOT_ENROLLED body */
    #[Test]
    public function e12_bus_scan_not_enrolled_is_200_with_the_student(): void
    {
        $fake = new FakeLegacy();
        $fake->studentRows['ST-1'] = $this->child();
        [$h] = $this->harness($fake);

        $r = $h->call(StudentController::class, 'busScan', ModuleHarness::request(
            'GET', '/api/bus_scan.php', ['jms' => 'ST-1'], [], '', ModuleHarness::bearerHeader($this->token('FAM-1', 'family')),
        ));

        $this->assertResponse(200, [
            'enrolled' => false,
            'state' => 'NOT_ENROLLED',
            'events' => [],
            'student' => $this->publicChild(),
        ], $r);
    }

    /** api/bus_scan.php:100-120 — enrolled, last event ON_BUS, the route block */
    #[Test]
    public function e12_bus_scan_enrolled_child_on_the_bus(): void
    {
        $fake = new FakeLegacy();
        $fake->studentRows['ST-1'] = $this->child();
        $fake->passengers['ST-1'] = [
            'u_id' => 'U-1', 'pickup_point' => 'Rond-point', 'direction' => 'aller', 'active' => 1,
            'route_name' => 'Ligne 1', 'plate' => 'KIN-1', 'departure_time' => '06:30:00', 'return_time' => '16:30:00',
        ];
        $fake->busEvents = [[
            'event' => 'ON_BUS', 'scanned_at' => '2026-11-12 06:45:00', 'source' => 'driver_manual', 'direction' => 'aller',
        ]];
        [$h] = $this->harness($fake);

        $r = $h->call(StudentController::class, 'busScan', ModuleHarness::request(
            'GET', '/api/bus_scan.php', ['jms' => 'ST-1'], [], '', ModuleHarness::bearerHeader($this->token('FAM-1', 'family')),
        ));

        $this->assertResponse(200, [
            'enrolled' => true,
            'state' => 'ON_BUS',
            'since' => '2026-11-12 06:45:00',
            'route' => [
                'name' => 'Ligne 1', 'plate' => 'KIN-1', 'pickup_point' => 'Rond-point',
                'departure' => '06:30:00', 'return' => '16:30:00',
            ],
            'events' => [['event' => 'ON_BUS', 'at' => '2026-11-12 06:45:00', 'direction' => 'aller', 'manual' => true]],
            'student' => $this->publicChild(),
        ], $r);
    }

    // ── E13-E21 the session-gated and open listings ──────────────────────────

    /** api/getClasses.php:5-9 — without a session, an empty list */
    #[Test]
    public function e13_get_classes_session_is_an_empty_list(): void
    {
        $r = (new ModuleHarness($this->ports(new FakeLegacy())))->call(SessionController::class, 'classesSession', ModuleHarness::request('GET', '/api/getClasses.php'));

        $this->assertResponse(200, [], $r);
    }

    /** api/get_archives_data.php:8-12 */
    #[Test]
    public function e14_get_archives_data_without_a_session_is_422(): void
    {
        $r = (new ModuleHarness($this->ports(new FakeLegacy())))->call(SessionController::class, 'archives', ModuleHarness::request('GET', '/api/get_archives_data.php'));

        $this->assertResponse(422, ['status' => 'error', 'message' => 'Paramètres manquants'], $r);
    }

    /** api/get_classes.php:7-9 — a missing school_id is a 200 with status error */
    #[Test]
    public function e15_get_classes_php_without_school_id(): void
    {
        [$h] = $this->harness();

        $r = $h->call(DeviceController::class, 'classesOpen', ModuleHarness::request('GET', '/api/get_classes.php'));

        $this->assertResponse(200, ['status' => 'error', 'message' => 'Missing school_id'], $r);
    }

    /** api/get_classes.php:35-40 */
    #[Test]
    public function e15_get_classes_php_with_no_class_is_status_empty(): void
    {
        [$h] = $this->harness();

        $r = $h->call(DeviceController::class, 'classesOpen', ModuleHarness::request('GET', '/api/get_classes.php', ['school_id' => 'SCH-1']));

        $this->assertResponse(200, [
            'status' => 'empty', 'message' => 'Aucune classe trouvée pour cette école.', 'classes' => [],
        ], $r);
    }

    /** api/get_classes.php:101-104 — a class carries its times and last-modified stamp */
    #[Test]
    public function e15_get_classes_php_success_lists_the_classes(): void
    {
        $fake = new FakeLegacy();
        $fake->classes = [[
            'id' => 1, 'class_level' => '6A', 'section' => 'A', 'teacher_id' => 'T-1',
            'arrival_time' => '07:30:00', 'departure_time' => '16:30:00', 'last_modified' => null,
        ]];
        [$h] = $this->harness($fake);

        $r = $h->call(DeviceController::class, 'classesOpen', ModuleHarness::request('GET', '/api/get_classes.php', ['school_id' => 'SCH-1']));

        $this->assertResponse(200, ['status' => 'success', 'classes' => [[
            'id' => 1, 'class_level' => '6A', 'section' => 'A', 'teacher_id' => 'T-1',
            'arrival_time' => '07:30:00', 'departure_time' => '16:30:00', 'last_modified' => null,
        ]]], $r);
    }

    /** api/get_students.php:6-14 — the open listing refuses a missing school_id */
    #[Test]
    public function e20_get_students_php_without_school_id(): void
    {
        [$h] = $this->harness();

        $r = $h->call(DeviceController::class, 'scanLog', ModuleHarness::request('GET', '/api/get_students.php', [], [], '', ModuleHarness::bearerHeader($this->token('SCH-1', 'admin'))));

        $this->assertResponse(200, ['status' => 'error', 'message' => 'Missing school_id'], $r);
    }

    /** api/get_students.php:91-105 — the day's log rows, `verify` a boolean */
    #[Test]
    public function e20_get_students_php_returns_the_day_log(): void
    {
        $fake = new FakeLegacy();
        $fake->scanLogs = [[
            'log_id' => 9, 'user_id' => 'ST-1', 'status' => 'Présent', 'timestamp' => '2026-11-12 07:10:00',
            'time_only' => '07:10:00', 'verify' => true,
        ]];
        [$h] = $this->harness($fake);

        $r = $h->call(DeviceController::class, 'scanLog', ModuleHarness::request('GET', '/api/get_students.php', ['school_id' => 'SCH-1'], [], '', ModuleHarness::bearerHeader($this->token('SCH-1', 'admin'))));

        $this->assertResponse(200, ['status' => 'success', 'data' => [[
            'log_id' => 9, 'user_id' => 'ST-1', 'status' => 'Présent', 'timestamp' => '2026-11-12 07:10:00',
            'time_only' => '07:10:00', 'verify' => true,
        ]]], $r);
        $this->assertSame([['scanLogsSince', ['since' => '1970-01-01 00:00:00', 'day' => date('Y-m-d')]]],
            array_values(array_filter($fake->calls, static fn (array $c): bool => $c[0] === 'scanLogsSince')));
    }

    /** api/get_staff.php:11-15 and api/get_teachers.php:11-15 — the no-session answer */
    #[Test]
    public function e17_and_e21_staff_listings_without_a_session(): void
    {
        $session = new SessionController(new \Plugins\SchoolApiV1\Application\Services\SessionEndpoints());

        $r = $session->staffList(ModuleHarness::request('GET', '/api/get_staff.php'));

        $this->assertResponse(200, ['status' => 'error', 'message' => 'Session invalide : school_id manquant'], $r);
    }

    /** api/get_staff_details.php:8-12 */
    #[Test]
    public function e18_get_staff_details_without_a_session_is_401(): void
    {
        $session = new SessionController(new \Plugins\SchoolApiV1\Application\Services\SessionEndpoints());

        $r = $session->staffDetails(ModuleHarness::request('GET', '/api/get_staff_details.php'));

        $this->assertResponse(401, ['error' => 'Unauthorized'], $r);
    }

    /** api/get_student_reintegration_data.php:17-19 */
    #[Test]
    public function e19_reintegration_without_a_session_is_422(): void
    {
        $session = new SessionController(new \Plugins\SchoolApiV1\Application\Services\SessionEndpoints());

        $r = $session->reintegration(ModuleHarness::request('GET', '/api/get_student_reintegration_data.php'));

        $this->assertResponse(422, ['status' => 'error', 'message' => 'Paramètres manquants'], $r);
    }

    /** getClasses.php / get_staff.php / verify_admin_pin.php / school_privacy.php / reset_staff_password.php / otherPayment.php — no-session answers */
    #[Test]
    public function e25_e27_e32_e47_session_answers(): void
    {
        $session = new SessionController(new \Plugins\SchoolApiV1\Application\Services\SessionEndpoints());
        $get = ModuleHarness::request('POST', '/x');

        $this->assertResponse(403, ['error' => 'School not logged in'], $session->otherPayment($get), 'otherPayment');
        $this->assertResponse(401, ['status' => 'error', 'message' => 'Session expirée.'], $session->resetStaffPassword($get), 'reset');
        $this->assertResponse(403, ['success' => false, 'error' => 'Non autorisé'], $session->schoolPrivacy($get), 'privacy');
        $this->assertResponse(401, ['status' => 'error', 'message' => 'Unauthorized'], $session->verifyAdminPin($get), 'verifyAdminPin');
    }

    // ── E22-E26 the parent's alerts and presence ─────────────────────────────

    /** api/notifications/list.php:26 require_method('GET') */
    #[Test]
    public function e22_notifications_list_refuses_post(): void
    {
        [$h] = $this->harness();

        $r = $h->call(ParentController::class, 'list', ModuleHarness::request('POST', '/api/notifications/list.php'));

        $this->assertResponse(405, [
            'error' => 'Méthode non autorisée.', 'message' => 'Méthode non autorisée.', 'code' => 'method_not_allowed',
        ], $r);
    }

    /** api/notifications/list.php:36-48 — an unknown type is shown as a message, not dropped */
    #[Test]
    public function e22_notifications_list_maps_an_unknown_type_to_message(): void
    {
        $fake = new FakeLegacy();
        $fake->familyNotifications = ['total' => 2, 'rows' => [
            ['id' => 11, 'type' => 'arrival', 'student_id' => 'ST-1', 'title' => 'Arrivée', 'body' => 'b', 'is_seen' => 1, 'created_ts' => 1794493200, 'created_at' => '2026-11-12 10:00:00'],
            ['id' => 12, 'type' => 'Mystery', 'student_id' => null, 'title' => 't', 'body' => null, 'is_seen' => 0, 'created_ts' => null, 'created_at' => '2026-11-12 09:00:00'],
        ]];
        [$h] = $this->harness($fake);

        $r = $h->call(ParentController::class, 'list', ModuleHarness::request(
            'GET', '/api/notifications/list.php', [], [], '', ModuleHarness::bearerHeader($this->token('FAM-1', 'family')),
        ));

        $this->assertResponse(200, [
            'items' => [
                ['id' => '11', 'type' => 'arrival', 'studentId' => 'ST-1', 'title' => 'Arrivée', 'body' => 'b',
                    'created_at' => gmdate('c', 1794493200), 'is_seen' => true],
                ['id' => '12', 'type' => 'message', 'studentId' => '', 'title' => 't', 'body' => '',
                    'created_at' => '2026-11-12 09:00:00', 'is_seen' => false],
            ],
            'page' => 1, 'pageSize' => 20, 'total' => 2,
        ], $r);
    }

    /** api/notifications/register.php:22-41 — the platform defaults to android */
    #[Test]
    public function e23_notifications_register_missing_token_is_400(): void
    {
        [$h] = $this->harness();

        $r = $h->call(ParentController::class, 'register', ModuleHarness::json('POST', '/api/notifications/register.php', ['platform' => 'ios'], ['Authorization' => 'Bearer ' . $this->token('FAM-1', 'family')]));

        $this->assertResponse(400, [
            'error' => 'Jeton de l’appareil manquant.', 'message' => 'Jeton de l’appareil manquant.', 'code' => 'missing_device_token',
        ], $r);
    }

    /** api/notifications/register.php:79-83 */
    #[Test]
    public function e23_notifications_register_success_counts_the_synced_rows(): void
    {
        [$h, $fake] = $this->harness();

        $r = $h->call(ParentController::class, 'register', ModuleHarness::json('POST', '/api/notifications/register.php', ['fcm_device_token' => 'FCM-9'], ['Authorization' => 'Bearer ' . $this->token('FAM-1', 'family')]));

        $this->assertResponse(200, [
            'success' => true, 'message' => 'Appareil enregistré pour les notifications.', 'syncedRows' => 1,
        ], $r);
        $this->assertSame([['registerDeviceToken', ['familyId' => 'FAM-1', 'token' => 'FCM-9', 'platform' => 'android']]], $fake->writes());
    }

    /** a token that cannot be stored is never reported as stored */
    #[Test]
    public function e23_notifications_register_when_unstorable_is_500(): void
    {
        $fake = new FakeLegacy();
        $fake->unavailableWrites = ['registerDeviceToken'];
        [$h] = $this->harness($fake);

        $r = $h->call(ParentController::class, 'register', ModuleHarness::json('POST', '/api/notifications/register.php', ['token' => 'T'], ['Authorization' => 'Bearer ' . $this->token('FAM-1', 'family')]));

        $this->assertResponse(500, [
            'error' => 'Erreur interne du serveur.', 'message' => 'Erreur interne du serveur.', 'code' => 'internal_error',
        ], $r);
    }

    /** api/notifications/seen.php:40-42 */
    #[Test]
    public function e24_notifications_seen_without_ids_is_400(): void
    {
        [$h] = $this->harness();

        $r = $h->call(ParentController::class, 'seen', ModuleHarness::json('POST', '/api/notifications/seen.php', [], ['Authorization' => 'Bearer ' . $this->token('FAM-1', 'family')]));

        $this->assertResponse(400, [
            'error' => 'Aucun identifiant de notification fourni.',
            'message' => 'Aucun identifiant de notification fourni.',
            'code' => 'missing_ids',
        ], $r);
    }

    /** api/notifications/seen.php:25-38 — a scalar id, duplicates and zeros dropped; updated is an int */
    #[Test]
    public function e24_notifications_seen_success_counts_the_updated_rows(): void
    {
        [$h, $fake] = $this->harness();

        $r = $h->call(ParentController::class, 'seen', ModuleHarness::json('POST', '/api/notifications/seen.php', ['ids' => [5, '5', 0, 7]], ['Authorization' => 'Bearer ' . $this->token('FAM-1', 'family')]));

        $this->assertResponse(200, ['success' => true, 'updated' => 2], $r);
        $this->assertSame([['markSeen', ['familyId' => 'FAM-1', 'ids' => [5, 7]]]], $fake->writes());
    }

    /** api/presence/me.php:36-70 — a teacher's identity and school */
    #[Test]
    public function e26_presence_for_a_teacher(): void
    {
        $fake = new FakeLegacy();
        $fake->identities['teacher|T-1'] = ['name' => 'Mme Kasongo', 'school_id' => 'SCH-1'];
        $fake->schools['SCH-1'] = $this->school();
        [$h] = $this->harness($fake);

        $r = $h->call(ParentController::class, 'presence', ModuleHarness::request(
            'GET', '/api/presence/me.php', [], [], '', ModuleHarness::bearerHeader($this->token('T-1', 'teacher')),
        ));

        $this->assertResponse(200, [
            'userId' => 'T_T-1', 'userType' => 'teacher', 'userName' => 'Mme Kasongo',
            'schoolId' => 'SCH-1', 'schoolName' => 'Lycée Test', 'city' => 'Kinshasa', 'country' => 'RDC',
        ], $r);
    }

    /** api/presence/me.php:57-69 — an admin's school is its sub, and the name falls back to the school's */
    #[Test]
    public function e26_presence_for_an_admin_falls_back_to_the_school_name(): void
    {
        $fake = new FakeLegacy();
        $fake->schools['SCH-1'] = $this->school();
        [$h] = $this->harness($fake);

        $r = $h->call(ParentController::class, 'presence', ModuleHarness::request(
            'GET', '/api/presence/me.php', [], [], '', ModuleHarness::bearerHeader($this->token('SCH-1', 'admin')),
        ));

        $this->assertResponse(200, [
            'userId' => 'A_SCH-1', 'userType' => 'admin', 'userName' => 'Lycée Test',
            'schoolId' => 'SCH-1', 'schoolName' => 'Lycée Test', 'city' => 'Kinshasa', 'country' => 'RDC',
        ], $r);
    }

    // ── E28-E31, E46 the device endpoints (no authentication in the legacy) ──

    /** api/save_arrival.php:13-16 — PHP's `!$x`, which refuses a school id of "0" */
    #[Test]
    public function e28_save_arrival_refuses_a_school_id_of_zero(): void
    {
        [$h] = $this->harness();

        $r = $h->call(DeviceController::class, 'saveArrival', ModuleHarness::json('POST', '/api/save_arrival.php', [
            'school_id' => '0', 'type' => 'class', 'id' => '6A', 'arrival_time' => '07:30',
        ]));

        $this->assertResponse(200, ['status' => 'error', 'message' => 'Paramètres manquants.'], $r);
    }

    /** api/save_arrival.php:70-72 */
    #[Test]
    public function e28_save_arrival_without_an_hour_is_refused(): void
    {
        [$h] = $this->harness();

        $r = $h->call(DeviceController::class, 'saveArrival', ModuleHarness::json('POST', '/api/save_arrival.php', [
            'school_id' => 'SCH-1', 'type' => 'class', 'id' => '6A',
        ]));

        $this->assertResponse(200, ['status' => 'error', 'message' => 'Aucune heure fournie.'], $r);
    }

    /** api/save_arrival.php:87-92 — the stored row is answered, the input is the fallback */
    #[Test]
    public function e28_save_arrival_success_answers_the_stored_times(): void
    {
        $fake = new FakeLegacy();
        $fake->arrivalRow = ['arrival_time' => '07:30:00', 'departure_time' => null, 'last_modified' => '2026-11-12 10:00:00'];
        [$h] = $this->harness($fake);

        $r = $h->call(DeviceController::class, 'saveArrival', ModuleHarness::json('POST', '/api/save_arrival.php', [
            'school_id' => 'SCH-1', 'type' => 'class', 'id' => '6A', 'time' => '07:30:00',
        ]));

        $this->assertResponse(200, [
            'status' => 'success', 'arrival_time' => '07:30:00', 'departure_time' => null, 'last_modified' => '2026-11-12 10:00:00',
        ], $r);
        $this->assertSame('07:30:00', $fake->writes()[0][1]['arrival']);
        $this->assertNull($fake->writes()[0][1]['departure'], 'a time-only request writes no departure');
    }

    /** api/save_attendance.php:29-33 — the form is `$_POST`: a JSON body is "missing" */
    #[Test]
    public function e29_save_attendance_with_a_json_body_is_missing_required_fields(): void
    {
        [$h] = $this->harness();

        $r = $h->call(DeviceController::class, 'saveAttendance', ModuleHarness::json('POST', '/api/save_attendance.php', [
            'user_id' => 'ST-1', 'school_id' => 'SCH-1', 'machine_ip' => '10.0.0.1', 'timestamp' => '2026-11-12 07:15:30',
        ]));

        $this->assertResponse(400, ['status' => 'error', 'message' => 'Missing required fields'], $r);
    }

    /** api/save_attendance.php:36-40 */
    #[Test]
    public function e29_save_attendance_with_a_bad_timestamp_is_400(): void
    {
        [$h] = $this->harness();

        $r = $h->call(DeviceController::class, 'saveAttendance', ModuleHarness::form('POST', '/api/save_attendance.php', [
            'user_id' => 'ST-1', 'school_id' => 'SCH-1', 'machine_ip' => '10.0.0.1', 'timestamp' => '12/11/2026 07:15',
        ]));

        $this->assertResponse(400, ['status' => 'error', 'message' => 'Invalid timestamp format'], $r);
    }

    /** api/save_attendance.php:238 — an accepted scan */
    #[Test]
    public function e29_save_attendance_accepted_scan_is_success(): void
    {
        [$h, $fake] = $this->harness();

        $r = $h->call(DeviceController::class, 'saveAttendance', ModuleHarness::form('POST', '/api/save_attendance.php', [
            'user_id' => 'ST-1', 'school_id' => 'SCH-1', 'machine_ip' => '10.0.0.1', 'timestamp' => '2026-11-12 07:15:30',
        ]));

        $this->assertResponse(200, [
            'status' => 'success', 'message' => 'Premier scan (Matin) enregistré avec succès.', 'linked_recorded' => 0,
        ], $r);
        $this->assertSame(['personId' => 'ST-1', 'timestamp' => '2026-11-12 07:15:30', 'machineIp' => '10.0.0.1'], $fake->writes()[0][1]);
    }

    /** api/save_attendance.php:247 — a refusal is a 200 with `inserted: false`, so the device drops it */
    #[Test]
    public function e29_save_attendance_refused_scan_is_a_200_with_inserted_false(): void
    {
        $fake = new FakeLegacy();
        $fake->scanReceipt = ['accepted' => false, 'message' => 'Scan ignoré : Le maximum de 2 scans par jour est déjà atteint.', 'linked_recorded' => 1];
        [$h] = $this->harness($fake);

        $r = $h->call(DeviceController::class, 'saveAttendance', ModuleHarness::form('POST', '/api/save_attendance.php', [
            'user_id' => 'ST-1', 'school_id' => 'SCH-1', 'machine_ip' => '10.0.0.1', 'timestamp' => '2026-11-12 07:15:30',
        ]));

        $this->assertResponse(200, [
            'status' => 'success',
            'message' => 'Scan ignoré : Le maximum de 2 scans par jour est déjà atteint.',
            'inserted' => false,
            'linked_recorded' => 1,
        ], $r);
    }

    /** a sibling refusal is the legacy's own 400 validation envelope, so the device keeps the scan */
    #[Test]
    public function e29_save_attendance_sibling_refusal_is_400_and_the_scan_is_kept(): void
    {
        $fake = new FakeLegacy();
        $fake->scanRefusal = 'Horodatage hors de la fenêtre acceptée.';
        [$h] = $this->harness($fake);

        $r = $h->call(DeviceController::class, 'saveAttendance', ModuleHarness::form('POST', '/api/save_attendance.php', [
            'user_id' => 'ST-1', 'school_id' => 'SCH-1', 'machine_ip' => '10.0.0.1', 'timestamp' => '2099-12-31 07:15:30',
        ]));

        $this->assertResponse(400, ['status' => 'error', 'message' => 'Horodatage hors de la fenêtre acceptée.'], $r);
    }

    /** an unwired scan intake answers 500, which keeps the scan in the device's queue */
    #[Test]
    public function e29_save_attendance_with_no_intake_is_500_so_the_device_keeps_the_scan(): void
    {
        $fake = new FakeLegacy();
        $fake->unavailableWrites = ['record'];
        [$h] = $this->harness($fake);

        $r = $h->call(DeviceController::class, 'saveAttendance', ModuleHarness::form('POST', '/api/save_attendance.php', [
            'user_id' => 'ST-1', 'school_id' => 'SCH-1', 'machine_ip' => '10.0.0.1', 'timestamp' => '2026-11-12 07:15:30',
        ]));

        $this->assertResponse(500, ['status' => 'error', 'message' => 'Erreur interne du serveur.'], $r);
    }

    /** api/save_fingerprint.php:11-14 — `isset()` on each field */
    #[Test]
    public function e30_save_fingerprint_missing_fields_is_success_false(): void
    {
        [$h] = $this->harness();

        $r = $h->call(DeviceController::class, 'saveFingerprint', ModuleHarness::json('POST', '/api/save_fingerprint.php', ['userid' => 'ST-1'], ModuleHarness::bearerHeader($this->token('SCH-1', 'admin'))));

        $this->assertResponse(200, ['success' => false, 'message' => 'Missing userid or template data.'], $r);
    }

    /** api/save_fingerprint.php:35 */
    #[Test]
    public function e30_save_fingerprint_success(): void
    {
        [$h, $fake] = $this->harness();

        $r = $h->call(DeviceController::class, 'saveFingerprint', ModuleHarness::json('POST', '/api/save_fingerprint.php', ['userid' => 'ST-1', 'template' => 'TPL'], ModuleHarness::bearerHeader($this->token('SCH-1', 'admin'))));

        $this->assertResponse(200, ['success' => true, 'message' => 'Template saved successfully'], $r);
        $this->assertSame([['saveFingerprint', ['userId' => 'ST-1', 'template' => 'TPL']]], $fake->writes());
    }

    /** api/save_user.php:12 — a non-POST prints nothing at all */
    #[Test]
    public function e31_save_user_get_prints_nothing(): void
    {
        [$h] = $this->harness();

        $r = $h->call(DeviceController::class, 'saveUser', ModuleHarness::request('GET', '/api/save_user.php', [], [], '', ModuleHarness::bearerHeader($this->token('SCH-1', 'admin'))));

        $this->assertSame(200, $r->getStatusCode());
        $this->assertSame('', $r->getContent());
    }

    /** api/save_user.php:19-21 */
    #[Test]
    public function e31_save_user_missing_ids_is_status_error(): void
    {
        [$h] = $this->harness();

        $r = $h->call(DeviceController::class, 'saveUser', ModuleHarness::form('POST', '/api/save_user.php', ['user_id' => 'ST-1'], [], ModuleHarness::bearerHeader($this->token('SCH-1', 'admin'))));

        $this->assertResponse(200, ['status' => 'error', 'message' => 'Missing required IDs.'], $r);
    }

    /** api/save_user.php:46 */
    #[Test]
    public function e31_save_user_success(): void
    {
        [$h] = $this->harness();

        $r = $h->call(DeviceController::class, 'saveUser', ModuleHarness::form('POST', '/api/save_user.php', [
            'user_id' => 'ST-1', 'school_id' => 'SCH-1', 'classroom' => '6A', 'left_thumb' => 'L', 'right_thumb' => 'R',
        ], [], ModuleHarness::bearerHeader($this->token('SCH-1', 'admin'))));

        $this->assertResponse(200, ['status' => 'success', 'message' => 'Données biométriques enregistrées !'], $r);
    }

    /**
     * THE BIOMETRIC WRITES ARE NOT ANONYMOUS, AT ANY LEVEL OF THE SWITCH.
     *
     * Both legacy endpoints have no authentication whatsoever — 39 and 50
     * lines, no session, no token (legacy: api/save_fingerprint.php:1-39,
     * legacy: api/save_user.php:1-50) — and `save_user.php` adds
     * `Access-Control-Allow-Origin: *` (legacy: api/save_user.php:2), so it
     * invites the write from any origin.
     *
     * The port used to reproduce that under the default `allow` level, because
     * `openEndpoint()`'s flag asks whether an endpoint RETURNS data and these
     * return only a status. The `reads` level is about disclosure, which is
     * the wrong axis: overwriting `users.fingerprint_template` replaces a
     * credential that cannot be reissued. So these two are always bearer,
     * whatever the switch says — the level is not even consulted.
     */
    #[Test]
    public function the_biometric_writes_refuse_an_anonymous_caller_at_every_level(): void
    {
        foreach (['allow', 'reads', 'all'] as $level) {
            [$h, $fake] = $this->harness(open: $level);

            $fp = $h->call(DeviceController::class, 'saveFingerprint', ModuleHarness::json(
                'POST',
                '/api/save_fingerprint.php',
                ['userid' => 'ST-1', 'template' => 'TPL'],
            ));
            $this->assertSame(401, $fp->getStatusCode(), "saveFingerprint at level {$level}");

            $su = $h->call(DeviceController::class, 'saveUser', ModuleHarness::form('POST', '/api/save_user.php', [
                'user_id' => 'ST-1', 'school_id' => 'SCH-1', 'left_thumb' => 'L', 'right_thumb' => 'R',
            ]));
            $this->assertSame(401, $su->getStatusCode(), "saveUser at level {$level}");

            // And nothing was written on the way to the refusal.
            $this->assertSame([], $fake->writes(), "a write happened at level {$level}");
        }
    }

    /** A token is not enough: a parent's token is refused, and a teacher's. */
    #[Test]
    public function the_biometric_writes_refuse_a_token_that_is_not_the_desk(): void
    {
        foreach (['family', 'parent', 'teacher'] as $role) {
            [$h, $fake] = $this->harness();

            $fp = $h->call(DeviceController::class, 'saveFingerprint', ModuleHarness::json(
                'POST',
                '/api/save_fingerprint.php',
                ['userid' => 'ST-1', 'template' => 'TPL'],
                ModuleHarness::bearerHeader($this->token('SCH-1', $role)),
            ));

            $this->assertSame(403, $fp->getStatusCode(), "saveFingerprint admitted a {$role} token");
            $this->assertSame([], $fake->writes(), "a {$role} token wrote a template");
        }
    }

    /**
     * `save_user.php` carries a school id, so it is BOUND: an admin token for
     * school A cannot enrol into school B. `save_fingerprint.php` has no
     * school id in its payload — the legacy keys only on `userid` — so it
     * gets the role check and no binding, which is recorded in PORT.md §3.2
     * rather than papered over.
     */
    #[Test]
    public function save_user_refuses_a_valid_token_for_another_school(): void
    {
        [$h] = $this->harness();

        $r = $h->call(DeviceController::class, 'saveUser', ModuleHarness::form('POST', '/api/save_user.php', [
            'user_id' => 'ST-1', 'school_id' => 'SCH-2', 'left_thumb' => 'L', 'right_thumb' => 'R',
        ], [], ModuleHarness::bearerHeader($this->token('SCH-1', 'admin'))));

        $this->assertSame(403, $r->getStatusCode());
    }

    /** api/update_sync_status.php:15-18 and :40 */
    #[Test]
    public function e46_update_sync_status_success_and_missing(): void
    {
        [$h] = $this->harness();

        $missing = $h->call(DeviceController::class, 'updateSyncStatus', ModuleHarness::form('POST', '/api/update_sync_status.php', ['school_id' => 'SCH-1']));
        $this->assertResponse(200, ['status' => 'error', 'message' => 'Données manquantes.'], $missing, 'missing');

        $ok = $h->call(DeviceController::class, 'updateSyncStatus', ModuleHarness::form('POST', '/api/update_sync_status.php', [
            'school_id' => 'SCH-1', 'machine_ip' => '10.0.0.1', 'userids' => 'ST-1,ST-2',
        ]));
        $this->assertResponse(200, ['status' => 'success', 'updated' => 2], $ok, 'success');
    }

    /** api/update_sync_status.php:10 — a GET prints nothing */
    #[Test]
    public function e46_update_sync_status_get_prints_nothing(): void
    {
        [$h] = $this->harness();

        $r = $h->call(DeviceController::class, 'updateSyncStatus', ModuleHarness::request('GET', '/api/update_sync_status.php'));

        $this->assertSame('', $r->getContent());
    }

    // ── E33-E34 the stock signatures (no authentication in the legacy) ───────

    /** api/stock_signature_pending.php:43-48 */
    #[Test]
    public function e34_stock_pending_without_a_school_is_400(): void
    {
        [$h] = $this->harness();

        $r = $h->call(DeviceController::class, 'stockPending', ModuleHarness::request('GET', '/api/stock_signature_pending.php', [], [], '', ModuleHarness::bearerHeader($this->token('SCH-1', 'admin'))));

        $this->assertResponse(400, ['pending' => false, 'error' => 'school_id manquant'], $r);
    }

    /** api/stock_signature_pending.php:74-76 — the poll answers cheaply when there is nothing */
    #[Test]
    public function e34_stock_pending_with_nothing_to_do(): void
    {
        [$h] = $this->harness();

        $r = $h->call(DeviceController::class, 'stockPending', ModuleHarness::request('GET', '/api/stock_signature_pending.php', ['school_id' => 'SCH-1'], [], '', ModuleHarness::bearerHeader($this->token('SCH-1', 'admin'))));

        $this->assertResponse(200, ['pending' => false], $r);
    }

    /** api/stock_signature_pending.php:88-98 and :143-161 — a verify request, with its template list */
    #[Test]
    public function e34_stock_pending_verify_request_carries_its_templates(): void
    {
        $fake = new FakeLegacy();
        $fake->pending = [
            'signature_id' => 'SIG-1', 'mode' => 'verify', 'subject_type' => 'staff', 'subject_id' => 'S-1',
            'subject_name' => 'Jean', 'summary' => 'Ramette', 'threshold' => 60, 'expires_in' => 120,
            'enrolled' => true, 'templates' => ['L', 'R'],
        ];
        [$h] = $this->harness($fake);

        $r = $h->call(DeviceController::class, 'stockPending', ModuleHarness::request('GET', '/api/stock_signature_pending.php', ['school_id' => 'SCH-1'], [], '', ModuleHarness::bearerHeader($this->token('SCH-1', 'admin'))));

        $this->assertResponse(200, [
            'pending' => true, 'signature_id' => 'SIG-1', 'mode' => 'verify', 'subject_type' => 'staff', 'subject_id' => 'S-1',
            'subject_name' => 'Jean', 'summary' => 'Ramette', 'threshold' => 60, 'expires_in' => 120,
            'enrolled' => true, 'templates' => ['L', 'R'],
        ], $r);
    }

    /** api/stock_signature_confirm.php:75-79 */
    #[Test]
    public function e33_stock_confirm_unknown_request_is_404(): void
    {
        [$h] = $this->harness();

        $r = $h->call(DeviceController::class, 'stockConfirm', ModuleHarness::form('POST', '/api/stock_signature_confirm.php', [
            'school_id' => 'SCH-1', 'signature_id' => 'NOPE', 'matched' => '1', 'score' => '90',
        ]));

        $this->assertResponse(404, ['status' => 'error', 'message' => 'Demande introuvable.'], $r);
    }

    /** api/stock_signature_confirm.php:86-89 — the school's threshold is re-applied to a match */
    #[Test]
    public function e33_stock_confirm_match_under_the_threshold_is_refused(): void
    {
        $fake = new FakeLegacy();
        $fake->signatureRequests['SIG-1'] = ['mode' => 'verify', 'threshold' => 70, 'status' => 'pending'];
        [$h, $fake] = $this->harness($fake);

        $r = $h->call(DeviceController::class, 'stockConfirm', ModuleHarness::form('POST', '/api/stock_signature_confirm.php', [
            'school_id' => 'SCH-1', 'signature_id' => 'SIG-1', 'matched' => '1', 'score' => '55',
        ]));

        $this->assertResponse(200, [
            'status' => 'success', 'signed' => false, 'score' => 55, 'student' => null,
            'message' => 'Échec de vérification enregistré.',
        ], $r);
        $verdict = $fake->writes()[0][1]['verdict'];
        $this->assertSame('failed', $verdict['status']);
        $this->assertSame('Score 55% inférieur au seuil requis de 70%.', $verdict['failure_reason']);
    }

    /** api/stock_signature_confirm.php:94-115 and :188-192 — an identified student, signed */
    #[Test]
    public function e33_stock_confirm_identify_mode_names_the_student(): void
    {
        $fake = new FakeLegacy();
        $fake->signatureRequests['SIG-2'] = ['mode' => 'identify', 'threshold' => 60, 'status' => 'pending'];
        $fake->activeStudents['ST-1'] = ['student_uniqid' => 'ST-1', 'full_name' => 'Amina K', 'class' => '6A'];
        [$h] = $this->harness($fake);

        $r = $h->call(DeviceController::class, 'stockConfirm', ModuleHarness::form('POST', '/api/stock_signature_confirm.php', [
            'school_id' => 'SCH-1', 'signature_id' => 'SIG-2', 'matched' => 'yes', 'score' => '91', 'matched_user_id' => 'ST-1',
        ]));

        $this->assertResponse(200, [
            'status' => 'success', 'signed' => true, 'score' => 91,
            'student' => ['id' => 'ST-1', 'name' => 'Amina K', 'class' => '6A'],
            'message' => 'Signature enregistrée.',
        ], $r);
    }

    /** api/stock_signature_confirm.php:124-160 — a request already resolved changes no row */
    #[Test]
    public function e33_stock_confirm_already_resolved_is_409_ignored(): void
    {
        $fake = new FakeLegacy();
        $fake->signatureRequests['SIG-3'] = ['mode' => 'verify', 'threshold' => 60, 'status' => 'signed'];
        $fake->verdictRows = 0;
        [$h] = $this->harness($fake);

        $r = $h->call(DeviceController::class, 'stockConfirm', ModuleHarness::form('POST', '/api/stock_signature_confirm.php', [
            'school_id' => 'SCH-1', 'signature_id' => 'SIG-3', 'matched' => '1', 'score' => '90',
        ]));

        $this->assertResponse(409, ['status' => 'ignored', 'message' => 'Demande déjà traitée, annulée ou expirée.'], $r);
    }

    /** a verdict the port cannot store is never acknowledged */
    #[Test]
    public function e33_stock_confirm_unstorable_verdict_is_500_server_error(): void
    {
        $fake = new FakeLegacy();
        $fake->signatureRequests['SIG-4'] = ['mode' => 'verify', 'threshold' => 60, 'status' => 'pending'];
        $fake->unavailableWrites = ['recordVerdict'];
        [$h] = $this->harness($fake);

        $r = $h->call(DeviceController::class, 'stockConfirm', ModuleHarness::form('POST', '/api/stock_signature_confirm.php', [
            'school_id' => 'SCH-1', 'signature_id' => 'SIG-4', 'matched' => '1', 'score' => '90',
        ]));

        $this->assertResponse(500, ['status' => 'error', 'message' => 'server_error'], $r);
    }

    // ── E35-E45 the student file, the children and the delays ────────────────

    /** The student as the legacy's student_public() shapes it. */
    private function publicChild(): array
    {
        return [
            'studentUniqid' => 'ST-1',
            'uId' => 'U-1',
            'fullName' => 'Amina K',
            'class' => '6A',
            'profilePic' => null,
            'schoolId' => 'SCH-1',
            'status' => 'active',
            'createdAt' => '2026-09-01 08:00:00',
        ];
    }

    private function parentFile(): FakeLegacy
    {
        $fake = new FakeLegacy();
        $fake->studentRows['ST-1'] = $this->child();
        $fake->schools['SCH-1'] = $this->school();

        return $fake;
    }

    /** api/student/attendance.php:21-24 */
    #[Test]
    public function e35_student_attendance_without_a_child_is_400(): void
    {
        [$h] = $this->harness();

        $r = $h->call(StudentController::class, 'attendance', ModuleHarness::request('GET', '/api/student/attendance.php', [], [], '', ModuleHarness::bearerHeader($this->token('FAM-1', 'family'))));

        $this->assertResponse(400, [
            'error' => 'Identifiant élève manquant.', 'message' => 'Identifiant élève manquant.', 'code' => 'missing_student_id',
        ], $r);
    }

    /** api/student/_student_repo.php:77-90 — an unknown child is 404 */
    #[Test]
    public function e35_student_attendance_unknown_child_is_404(): void
    {
        [$h] = $this->harness();

        $r = $h->call(StudentController::class, 'attendance', ModuleHarness::request('GET', '/api/student/attendance.php', ['jms' => 'NOPE'], [], '', ModuleHarness::bearerHeader($this->token('FAM-1', 'family'))));

        $this->assertResponse(404, [
            'error' => 'Élève introuvable.', 'message' => 'Élève introuvable.', 'code' => 'student_not_found',
        ], $r);
    }

    /** api/student/_student_repo.php:132-144 — a child that exists, and is not this parent's */
    #[Test]
    public function e35_student_attendance_someone_elses_child_is_403(): void
    {
        $fake = $this->parentFile();
        [$h] = $this->harness($fake);

        $r = $h->call(StudentController::class, 'attendance', ModuleHarness::request('GET', '/api/student/attendance.php', ['jms' => 'ST-1'], [], '', ModuleHarness::bearerHeader($this->token('FAM-OTHER', 'family'))));

        $this->assertResponse(403, [
            'error' => 'Vous n’êtes pas autorisé à voir cet élève.',
            'message' => 'Vous n’êtes pas autorisé à voir cet élève.',
            'code' => 'forbidden',
        ], $r);
    }

    /** api/student/attendance.php:36-46 — the four-part attendance shape */
    #[Test]
    public function e35_student_attendance_success_shape(): void
    {
        $fake = $this->parentFile();
        $fake->countsFragment = ['presences' => 12, 'absences' => 2, 'retards' => 1];
        $fake->scoresFragment = ['classBlocks' => [], 'overallAverage' => 74];
        [$h] = $this->harness($fake);

        $r = $h->call(StudentController::class, 'attendance', ModuleHarness::request('GET', '/api/student/attendance.php', ['jms' => 'ST-1'], [], '', ModuleHarness::bearerHeader($this->token('FAM-1', 'family'))));

        $this->assertResponse(200, [
            'student' => $this->publicChild(),
            'today' => ['label' => 'Absent', 'arrival' => null, 'expectedArrival' => null, 'expectedDeparture' => null, 'color' => '#dc2626'],
            'stats' => ['presences' => 12, 'absences' => 2, 'retards' => 1, 'overallAverage' => 74],
            'weekly' => ['points' => [], 'presentCount' => 0, 'absentCount' => 0, 'retardCount' => 0, 'rate' => 0],
        ], $r);
    }

    /** api/student/performance.php:36-40 */
    #[Test]
    public function e43_student_performance_success_shape(): void
    {
        $fake = $this->parentFile();
        $fake->scoresFragment = ['classBlocks' => [['class' => '6A']], 'overallAverage' => 61];
        [$h] = $this->harness($fake);

        $r = $h->call(StudentController::class, 'performance', ModuleHarness::request('GET', '/api/student/performance.php', ['jms' => 'ST-1'], [], '', ModuleHarness::bearerHeader($this->token('FAM-1', 'family'))));

        $this->assertResponse(200, [
            'student' => $this->publicChild(),
            'overallAverage' => 61,
            'classBlocks' => [['class' => '6A']],
        ], $r);
    }

    /** api/student/feed.php:33-35 and api/student/_student_repo.php:506-535 — the post mapped to the client shape */
    #[Test]
    public function e42_student_feed_maps_each_post(): void
    {
        $fake = $this->parentFile();
        $fake->feedRows = [[
            'post_id' => 'P-1', 'text_content' => 'Sortie scolaire', 'image_name' => null,
            'created_at' => '2026-11-10 09:00:00', 'school_name' => 'Lycée Test', 'school_logo' => null,
        ]];
        [$h] = $this->harness($fake);

        $r = $h->call(StudentController::class, 'feedSlice', ModuleHarness::request('GET', '/api/student/feed.php', ['jms' => 'ST-1'], [], '', ModuleHarness::bearerHeader($this->token('FAM-1', 'family'))));

        $this->assertResponse(200, ['items' => [[
            'postId' => 'P-1', 'schoolName' => 'Lycée Test', 'schoolLogo' => null,
            'textContent' => 'Sortie scolaire', 'imageName' => null, 'createdAt' => '2026-11-10 09:00:00',
        ]]], $r);
    }

    /** api/student/bulletins.php:31-34 and api/student/_student_repo.php:786-803 — a relative PDF path becomes an absolute URL on the request's origin */
    #[Test]
    public function e36_student_bulletins_absolutises_the_pdf_path(): void
    {
        $fake = $this->parentFile();
        $fake->bulletinRows = [
            ['id' => '4', 'class_level' => '6e', 'period' => 'T1', 'pdf_path' => 'uploads/bulletins/b4.pdf', 'academic_year' => '2026-2027',
             'shared_by' => 'Admin', 'shared_at' => '2026-11-01 10:00:00', 'is_opened' => 0],
        ];
        [$h] = $this->harness($fake);

        $r = $h->call(StudentController::class, 'bulletins', ModuleHarness::request('GET', '/api/student/bulletins.php', ['jms' => 'ST-1'], [], '', ModuleHarness::bearerHeader($this->token('FAM-1', 'family'))));

        $this->assertResponse(200, [
            'student' => $this->publicChild(),
            'items' => [[
                'id' => 4, 'classLevel' => '6e', 'period' => 'T1', 'pdfUrl' => 'http://localhost/uploads/bulletins/b4.pdf',
                'academicYear' => '2026-2027', 'sharedBy' => 'Admin', 'sharedAt' => '2026-11-01 10:00:00', 'isOpened' => false,
            ]],
        ], $r);
    }

    /** api/student/receipts.php:31-41 — the receipt, the rates and the month tracker */
    #[Test]
    public function e45_student_receipts_shape(): void
    {
        $fake = $this->parentFile();
        $fake->receiptRows = [[
            'payment_id' => '0000000001', 'payment_date' => '', 'time_inserted' => '2026-10-01 08:00:00',
            'motife' => 'Minerval', 'payment' => 50, 'balance' => 25.5, 'currency' => null, 'school_year' => 2026,
        ]];
        [$h] = $this->harness($fake);

        $r = $h->call(StudentController::class, 'receipts', ModuleHarness::request('GET', '/api/student/receipts.php', ['jms' => 'ST-1'], [], '', ModuleHarness::bearerHeader($this->token('FAM-1', 'family'))));

        $this->assertResponse(200, [
            'student' => $this->publicChild(),
            'school' => [
                'schoolId' => 'SCH-1', 'schoolName' => 'Lycée Test', 'schoolLogo' => null,
                'schoolMotto' => 'Ut prosim', 'status' => 'active',
            ],
            'items' => [[
                'paymentId' => '0000000001', 'date' => '2026-10-01 08:00:00', 'motife' => 'Minerval',
                'amount' => 50.0, 'balance' => 25.5, 'currency' => 'USD', 'schoolYear' => '2026',
            ]],
            'rates' => ['USD' => 1.0, 'CDF' => 2800.0, 'UGX' => 3700.0],
            'monthTracker' => ['feeType' => 'Minerval', 'schoolYear' => '2026', 'yearLabel' => '2026 / 2027', 'months' => []],
        ], $r);
    }

    /** api/student/profile.php:40-61 — the whole profile, in the legacy's key order */
    #[Test]
    public function e44_student_profile_is_the_full_legacy_shape_in_order(): void
    {
        $fake = $this->parentFile();
        $fake->familyRows['FAM-1'] = $this->family();
        $fake->scoresFragment = ['classBlocks' => [], 'overallAverage' => 0];
        $fake->privacyTable = ['student_scores' => 'disabled', 'mobile_payment' => 'active'];
        [$h] = $this->harness($fake);

        $r = $h->call(StudentController::class, 'profile', ModuleHarness::request('GET', '/api/student/profile.php', ['jms' => 'ST-1'], [], '', ModuleHarness::bearerHeader($this->token('FAM-1', 'family'))));

        $body = json_decode($r->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(200, $r->getStatusCode());
        $this->assertSame(
            ['student', 'school', 'today', 'stats', 'weekly', 'classBlocks', 'feed', 'delay', 'details', 'family', 'privacy'],
            array_keys($body),
            'top-level key order',
        );
        $this->assertSame(['presences', 'absences', 'retards', 'overallAverage'], array_keys($body['stats']));
        $this->assertSame('05/03/2014', $body['details']['birthDate'], 'd/m/Y');
        $this->assertNull($body['delay']);
        $this->assertSame(['student_scores' => 'disabled', 'mobile_payment' => 'active'], $body['privacy']);
        $this->assertSame('Parent Test', $body['family']['parentName']);
    }

    /** api/student/children.php:45-70 — a child at a suspended school carries the notice */
    #[Test]
    public function e39_children_marks_the_child_of_a_suspended_school(): void
    {
        $fake = new FakeLegacy();
        $fake->childRows['FAM-1'] = [
            $this->child(['_school_name' => 'Lycée Test', '_school_status' => 'deactivated', '_school_logo' => null]),
        ];
        [$h] = $this->harness($fake);

        $r = $h->call(StudentController::class, 'children', ModuleHarness::request('GET', '/api/student/children.php', [], [], '', ModuleHarness::bearerHeader($this->token('FAM-1', 'family'))));

        $body = json_decode($r->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(200, $r->getStatusCode());
        $item = $body['items'][0];
        $this->assertSame('Lycée Test', $item['schoolName']);
        $this->assertTrue($item['schoolDisconnected']);
        $this->assertSame('student', $item['disconnectedInfo']['scope']);
        $this->assertSame(
            "L'accès de cette école à Elimu a été suspendu. Vos autres enfants restent accessibles.",
            $item['disconnectedInfo']['message'],
        );
        $this->assertSame(['scope', 'message', 'school', 'reference', 'support'], array_keys($item['disconnectedInfo']));
    }

    /** api/student/children.php:25-27 */
    #[Test]
    public function e39_children_for_a_teacher_is_403(): void
    {
        [$h] = $this->harness();

        $r = $h->call(StudentController::class, 'children', ModuleHarness::request('GET', '/api/student/children.php', [], [], '', ModuleHarness::bearerHeader($this->token('T-1', 'teacher'))));

        $this->assertResponse(403, [
            'error' => 'Réservé aux comptes parents.', 'message' => 'Réservé aux comptes parents.', 'code' => 'forbidden',
        ], $r);
    }

    /** api/student/delays.php:21-33 */
    #[Test]
    public function e41_delays_lists_the_family_requests(): void
    {
        $fake = new FakeLegacy();
        $fake->delayRows = [[
            'id' => 3, 'student_id' => 'ST-1', 'student_name' => 'Amina K', 'class_name' => '6A', 'school_id' => 'SCH-1',
            'amount_usd' => '40', 'expiry_date' => '2026-12-01', 'reason' => 'Revenu', 'status' => 'pending',
            'time_inserted' => '2026-11-10 08:00:00',
        ]];
        [$h] = $this->harness($fake);

        $r = $h->call(StudentController::class, 'delays', ModuleHarness::request('GET', '/api/student/delays.php', [], [], '', ModuleHarness::bearerHeader($this->token('FAM-1', 'family'))));

        $this->assertResponse(200, ['items' => [[
            'id' => 3, 'studentId' => 'ST-1', 'studentName' => 'Amina K', 'className' => '6A', 'amountUsd' => 40.0,
            'expiryDate' => '2026-12-01', 'reason' => 'Revenu', 'status' => 'pending', 'timeInserted' => '2026-11-10 08:00:00',
        ]]], $r);
    }

    /** api/student/delay_request.php:30-50 — the validation, in order */
    #[Test]
    public function e40_delay_request_refuses_an_empty_list(): void
    {
        [$h] = $this->harness();

        $r = $h->call(StudentController::class, 'requestDelay', ModuleHarness::json('POST', '/api/student/delay_request.php', ['studentIds' => []], ['Authorization' => 'Bearer ' . $this->token('FAM-1', 'family')]));

        $this->assertResponse(400, ['error' => 'Sélectionnez au moins un élève.', 'message' => 'Sélectionnez au moins un élève.', 'code' => 'no_student'], $r);
    }

    /** api/student/delay_request.php:39-41 */
    #[Test]
    public function e40_delay_request_refuses_a_zero_amount(): void
    {
        [$h] = $this->harness();

        $r = $h->call(StudentController::class, 'requestDelay', ModuleHarness::json('POST', '/api/student/delay_request.php', [
            'studentIds' => ['ST-1'], 'amount' => 0, 'expiry' => '2999-01-01', 'reason' => 'x',
        ], ['Authorization' => 'Bearer ' . $this->token('FAM-1', 'family')]));

        $this->assertResponse(400, ['error' => 'Montant invalide.', 'message' => 'Montant invalide.', 'code' => 'bad_amount'], $r);
    }

    /** api/student/delay_request.php:45-47 — a date in the past */
    #[Test]
    public function e40_delay_request_refuses_a_past_expiry(): void
    {
        [$h] = $this->harness();

        $r = $h->call(StudentController::class, 'requestDelay', ModuleHarness::json('POST', '/api/student/delay_request.php', [
            'studentIds' => ['ST-1'], 'amount' => 10, 'expiry' => '2001-01-01', 'reason' => 'x',
        ], ['Authorization' => 'Bearer ' . $this->token('FAM-1', 'family')]));

        $this->assertResponse(400, [
            'error' => "La date d'expiration doit être future.", 'message' => "La date d'expiration doit être future.", 'code' => 'past_expiry',
        ], $r);
    }

    /** api/student/delay_request.php:112-114 */
    #[Test]
    public function e40_delay_request_success_reports_inserted_and_skipped(): void
    {
        $fake = new FakeLegacy();
        $fake->delayRequestResult = ['inserted' => 1, 'skipped' => ['Bob']];
        [$h, $fake] = $this->harness($fake);

        $r = $h->call(StudentController::class, 'requestDelay', ModuleHarness::json('POST', '/api/student/delay_request.php', [
            'studentIds' => ['ST-1', 'ST-2'], 'amount' => '40', 'expiry' => '2999-01-01', 'reason' => 'Revenu',
        ], ['Authorization' => 'Bearer ' . $this->token('FAM-1', 'family')]));

        $this->assertResponse(200, [
            'success' => true, 'inserted' => 1, 'skipped' => ['Bob'],
            'message' => "Demande envoyée, en attente d'approbation...",
        ], $r);
        $this->assertSame(40.0, $fake->writes()[0][1]['amount']);
    }

    /** api/student/delay_request.php:116-118 */
    #[Test]
    public function e40_delay_request_for_no_valid_child_is_400(): void
    {
        [$h] = $this->harness();

        $r = $h->call(StudentController::class, 'requestDelay', ModuleHarness::json('POST', '/api/student/delay_request.php', [
            'studentIds' => ['NOPE'], 'amount' => 10, 'expiry' => '2999-01-01', 'reason' => 'x',
        ], ['Authorization' => 'Bearer ' . $this->token('FAM-1', 'family')]));

        $this->assertResponse(400, [
            'error' => 'Aucun élève valide trouvé.', 'message' => 'Aucun élève valide trouvé.', 'code' => 'no_valid_student',
        ], $r);
    }

    /** api/student/chat_contacts.php:21-25 and :29-32 — two entries per school, the admin and the parents' group */
    #[Test]
    public function e37_chat_contacts_lists_the_admin_and_the_parents_group(): void
    {
        $fake = new FakeLegacy();
        $fake->childRows['FAM-1'] = [
            $this->child(['_school_name' => 'Lycée Test', '_school_logo' => null, '_school_status' => 'active']),
        ];
        [$h] = $this->harness($fake);

        $r = $h->call(StudentController::class, 'chatContacts', ModuleHarness::request('GET', '/api/student/chat_contacts.php', [], [], '', ModuleHarness::bearerHeader($this->token('FAM-1', 'family'))));

        $this->assertResponse(200, [
            'userId' => 'P_FAM-1',
            'contacts' => [
                ['id' => 'A_SCH-1', 'schoolId' => 'SCH-1', 'name' => 'Lycée Test - Administration', 'logo' => null, 'kind' => 'admin'],
                ['id' => 'G_PARENTS_SCH-1', 'schoolId' => 'SCH-1', 'name' => 'Admin & Groupe Parents - Lycée Test', 'logo' => null, 'kind' => 'group'],
            ],
        ], $r);
    }

    /** api/student/chat_notify.php:31-33 — only an administration recipient is notified */
    #[Test]
    public function e38_chat_notify_to_a_non_admin_receiver_is_notified_zero(): void
    {
        [$h] = $this->harness();

        $r = $h->call(StudentController::class, 'chatNotify', ModuleHarness::json('POST', '/api/student/chat_notify.php', [
            'receiverId' => 'T_1',
        ], ['Authorization' => 'Bearer ' . $this->token('FAM-1', 'family')]));

        $this->assertResponse(200, ['success' => true, 'notified' => 0], $r);
    }

    /** api/student/chat_notify.php:40-44 — a family with no child in that school notifies nobody */
    #[Test]
    public function e38_chat_notify_to_a_school_the_family_does_not_use_is_notified_zero(): void
    {
        [$h, $fake] = $this->harness();

        $r = $h->call(StudentController::class, 'chatNotify', ModuleHarness::json('POST', '/api/student/chat_notify.php', [
            'receiverId' => 'A_SCH-9', 'text' => 'Bonjour',
        ], ['Authorization' => 'Bearer ' . $this->token('FAM-1', 'family')]));

        $this->assertResponse(200, ['success' => true, 'notified' => 0], $r);
        $this->assertSame([], $fake->writes());
    }

    /** api/student/chat_notify.php:46-54 — a message to the school's administration */
    #[Test]
    public function e38_chat_notify_to_a_school_the_family_uses_notifies_the_admin(): void
    {
        $fake = new FakeLegacy();
        $fake->childRows['FAM-1'] = [$this->child(['school_id' => 'SCH-1'])];
        $fake->families['FAM-1'] = $this->family();
        [$h, $fake] = $this->harness($fake);

        $r = $h->call(StudentController::class, 'chatNotify', ModuleHarness::json('POST', '/api/student/chat_notify.php', [
            'receiverId' => 'A_SCH-1', 'conversationId' => 'C-1', 'text' => 'Bonjour',
        ], ['Authorization' => 'Bearer ' . $this->token('FAM-1', 'family')]));

        $this->assertResponse(200, ['success' => true, 'notified' => 1], $r);
        $this->assertSame([['notifyAdmin', [
            'schoolId' => 'SCH-1', 'category' => 'messages', 'title' => 'Nouveau message',
            'body' => 'Parent · Parent Test : Bonjour',
            'data' => ['conversationId' => 'C-1', 'senderId' => 'P_FAM-1'],
        ]]], $fake->writes());
    }

    // ── E39 helpers ──────────────────────────────────────────────────────────

    /** The public key set of a profile's student is pinned by publicChild(). */
    #[Test]
    public function the_public_student_has_the_eight_legacy_keys_in_order(): void
    {
        $this->assertSame(
            ['studentUniqid', 'uId', 'fullName', 'class', 'profilePic', 'schoolId', 'status', 'createdAt'],
            array_keys($this->publicChild()),
        );
    }

    // ── gaps the falsifiability pass found (each names the mutant it kills) ──

    /** student/profile.php: a child at a suspended school is refused per child, scope student (kills M06, M49) */
    #[Test]
    public function e44_profile_of_a_child_at_a_suspended_school_is_403_scope_student(): void
    {
        $fake = $this->parentFile();
        $fake->schools['SCH-1'] = $this->school(['status' => 'suspendu']);
        [$h] = $this->harness($fake);

        $r = $h->call(StudentController::class, 'profile', ModuleHarness::request(
            'GET', '/api/student/profile.php', ['jms' => 'ST-1'], [], '', ModuleHarness::bearerHeader($this->token('FAM-1', 'family')),
        ));

        $this->assertResponse(403, [
            'error' => 'school_disconnected',
            'code' => 'school_disconnected',
            'scope' => 'student',
            'message' => "L'accès de cette école à Elimu a été suspendu. Vos autres enfants restent accessibles.",
            'school' => ['name' => 'Lycée Test', 'code' => 'SCH-1', 'logo' => '', 'city' => 'Kinshasa', 'country' => 'RDC', 'email' => 'ecole@example.test'],
            'reference' => 'ELM-SCH1',
            'support' => [
                'email' => 'support@elimudrc.com',
                'email_alt' => 'elimudrc@gmail.com',
                'phone_cd' => '+243997179108',
                'phone_ug' => '+256703035070',
                'site' => 'https://elimudrc.com',
                'address' => 'Boulevard du 30 Juin, Kinshasa — République Démocratique du Congo',
                'hours' => 'Lundi – Vendredi, 08h00 – 17h00 (GMT+1)',
            ],
        ], $r);
    }

    /** the super admin is exempt from the per-child school gate, as the legacy exempts it (kills M49) */
    #[Test]
    public function e44_the_super_admin_is_not_gated_by_the_school_status(): void
    {
        $fake = $this->parentFile();
        $fake->schools['SCH-1'] = $this->school(['status' => 'suspendu']);
        [$h] = $this->harness($fake);

        $r = $h->call(StudentController::class, 'profile', ModuleHarness::request(
            'GET', '/api/student/profile.php', ['jms' => 'ST-1'], [], '', ModuleHarness::bearerHeader($this->token('SA-1', 'super_admin')),
        ));

        $this->assertSame(200, $r->getStatusCode());
    }

    /** a teacher's suspended school refuses the token before any work (kills M41) */
    #[Test]
    public function e26_a_suspended_teachers_school_refuses_the_token(): void
    {
        $fake = new FakeLegacy();
        $fake->gateRows['T-1'] = $this->school(['status' => 'deactivated']);
        [$h] = $this->harness($fake);

        $r = $h->call(ParentController::class, 'presence', ModuleHarness::request(
            'GET', '/api/presence/me.php', [], [], '', ModuleHarness::bearerHeader($this->token('T-1', 'teacher')),
        ));

        $this->assertSame(403, $r->getStatusCode());
        $this->assertSame('session', json_decode($r->getContent(), true)['scope']);
    }

    /** a parent with no name on the family row is shown as "Parent" (kills M42) */
    #[Test]
    public function e26_presence_for_a_parent_without_a_name_is_parent(): void
    {
        $fake = new FakeLegacy();
        $fake->families['FAM-1'] = $this->family(['parent_name' => '']);
        $fake->schools['SCH-1'] = $this->school();
        [$h] = $this->harness($fake);

        $r = $h->call(ParentController::class, 'presence', ModuleHarness::request(
            'GET', '/api/presence/me.php', [], [], '', ModuleHarness::bearerHeader($this->token('FAM-1', 'family')),
        ));

        $this->assertSame('Parent', json_decode($r->getContent(), true)['userName']);
    }

    /** the event audience defaults to "tous" when the client sends none (kills M28) */
    #[Test]
    public function e08_admin_events_audience_defaults_to_tous(): void
    {
        $fake = new FakeLegacy();
        [$h] = $this->harness($fake);

        $h->call(AdminController::class, 'events', ModuleHarness::request(
            'POST', '/api/admin/events.php', ['action' => 'create'], [],
            (string) json_encode(['title' => 'Rentrée', 'start_date' => '2026-11-20']),
            ModuleHarness::bearerHeader($this->token('SCH-1', 'admin')),
        ));

        $this->assertSame('tous', $fake->writes()[0][1]['fields']['audience']);
    }

    /** the upcoming list is clamped to twenty whatever the client asks (kills M50) */
    #[Test]
    public function e08_admin_events_upcoming_is_clamped_to_twenty(): void
    {
        $fake = new FakeLegacy();
        [$h] = $this->harness($fake);

        $r = $h->call(AdminController::class, 'events', ModuleHarness::request(
            'GET', '/api/admin/events.php', ['action' => 'upcoming', 'limit' => '50'], [],
            '', ModuleHarness::bearerHeader($this->token('SCH-1', 'admin')),
        ));

        $this->assertSame(200, $r->getStatusCode());
        $this->assertSame(20, array_values(array_filter($fake->calls, static fn (array $c): bool => $c[0] === 'upcomingEvents'))[0][1]['limit']);
    }
    /**
     * The school PC's poll and the attendance log answer nothing to an anonymous caller:
     * stock_signature_pending.php returns every enrolled template of the school, and
     * get_students.php the day's log across the database (PORT.md section 3.2).
     */
    #[Test]
    public function device_reads_of_templates_and_the_day_log_refuse_an_anonymous_caller(): void
    {
        $fake = new FakeLegacy();
        $fake->pending = ['signature_id' => 'SIG-1', 'mode' => 'identify', 'enrolled' => true, 'templates' => ['TPL-SENTINEL-ANON']];
        $fake->scanLogs = [['log_id' => 9, 'user_id' => 'ST-1', 'status' => 'Présent', 'timestamp' => '2026-11-12 07:10:00', 'time_only' => '07:10:00', 'verify' => true]];
        [$h] = $this->harness($fake);

        $pending = $h->call(DeviceController::class, 'stockPending', ModuleHarness::request('GET', '/api/stock_signature_pending.php', ['school_id' => 'SCH-1']));
        $this->assertResponse(401, [
            'error' => 'Jeton d’autorisation manquant.', 'message' => 'Jeton d’autorisation manquant.', 'code' => 'missing_token',
        ], $pending, 'stock pending, anonymous');
        $this->assertStringNotContainsString('TPL-SENTINEL-ANON', (string) $pending->getContent());

        $log = $h->call(DeviceController::class, 'scanLog', ModuleHarness::request('GET', '/api/get_students.php', ['school_id' => 'SCH-1']));
        $this->assertResponse(401, [
            'error' => 'Jeton d’autorisation manquant.', 'message' => 'Jeton d’autorisation manquant.', 'code' => 'missing_token',
        ], $log, 'day log, anonymous');

        // Refused before any port is touched: the fake recorded no read.
        $this->assertSame([], array_values(array_filter($fake->calls, static fn (array $c): bool => in_array($c[0], ['nextPending', 'scanLogsSince'], true))));
    }

    /** stock_signature_pending.php is the school's own admin, for that school, and nobody else. */
    #[Test]
    public function stock_pending_admits_only_the_admin_whose_school_is_asked_for(): void
    {
        $fake = new FakeLegacy();
        $fake->pending = ['signature_id' => 'SIG-1', 'mode' => 'verify', 'enrolled' => true, 'templates' => ['L']];
        [$h] = $this->harness($fake);
        // another school's admin
        $other = $h->call(DeviceController::class, 'stockPending', ModuleHarness::request('GET', '/api/stock_signature_pending.php', ['school_id' => 'SCH-1'], [], '', ModuleHarness::bearerHeader($this->token('SCH-2', 'admin'))));
        $this->assertResponse(403, ['error' => 'Réservé à l’administration de l’école.', 'message' => 'Réservé à l’administration de l’école.', 'code' => 'forbidden'], $other, 'other school');

        // a role this endpoint does not admit, even inside the school
        foreach (['teacher', 'receptionist', 'accountant', 'parent'] as $role) {
            $r = $h->call(DeviceController::class, 'stockPending', ModuleHarness::request('GET', '/api/stock_signature_pending.php', ['school_id' => 'SCH-1'], [], '', ModuleHarness::bearerHeader($this->token('SCH-1', $role))));
            $this->assertSame(403, $r->getStatusCode(), $role);
        }

        // the school's own admin is the one admitted
        $own = $h->call(DeviceController::class, 'stockPending', ModuleHarness::request('GET', '/api/stock_signature_pending.php', ['school_id' => 'SCH-1'], [], '', ModuleHarness::bearerHeader($this->token('SCH-1', 'admin'))));
        $this->assertSame(200, $own->getStatusCode());
    }

    /** api/api.php's template reads are the school's admin's, for that school, and nobody else's. */
    #[Test]
    public function api_php_template_reads_refuse_another_schools_admin(): void
    {
        [$h] = $this->harness(new FakeLegacy());
        foreach (['get_students', 'get_teachers_staff'] as $action) {
            $other = $h->call(DeviceController::class, 'dispatch', ModuleHarness::request('GET', '/api/api.php', ['action' => $action, 'school_id' => 'SCH-1', 'class' => '6A'], [], '', ModuleHarness::bearerHeader($this->token('SCH-2', 'admin'))));
            $this->assertSame(403, $other->getStatusCode(), $action);
            $teacher = $h->call(DeviceController::class, 'dispatch', ModuleHarness::request('GET', '/api/api.php', ['action' => $action, 'school_id' => 'SCH-1', 'class' => '6A'], [], '', ModuleHarness::bearerHeader($this->token('SCH-1', 'teacher'))));
            $this->assertSame(403, $teacher->getStatusCode(), $action . ' teacher');
        }
    }

    /** get_students.php admits the school's admin and receptionist, for that school. */
    #[Test]
    public function the_day_log_admits_the_school_desk_and_refuses_the_rest(): void
    {
        $fake = new FakeLegacy();
        $fake->scanLogs = [];
        [$h] = $this->harness($fake);
        $call = fn (string $sub, string $role) => $h->call(DeviceController::class, 'scanLog', ModuleHarness::request('GET', '/api/get_students.php', ['school_id' => 'SCH-1'], [], '', ModuleHarness::bearerHeader($this->token($sub, $role))));

        $this->assertSame(200, $call('SCH-1', 'receptionist')->getStatusCode());
        $this->assertSame(200, $call('SCH-1', 'admin')->getStatusCode());
        $this->assertSame(403, $call('SCH-1', 'accountant')->getStatusCode());
        $this->assertSame(403, $call('SCH-1', 'teacher')->getStatusCode());
        $this->assertSame(403, $call('SCH-2', 'admin')->getStatusCode());
    }
}
