<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Application\Services;

use Plugins\SchoolApiV1\Application\Contracts\SchoolStatusGate;
use Plugins\SchoolApiV1\Application\Support\LegacyCall;
use Plugins\SchoolApiV1\Application\Support\LegacyReply;
use Plugins\SchoolApiV1\Domain\School\DisconnectionNotice;
use Plugins\SchoolApiV1\Domain\School\SchoolStatus;
use Plugins\SchoolApiV1\Domain\Session\LegacyJwt;

/**
 * The legacy's authentication and tenant gate, in one place.
 *
 * Mirrors `require_auth()` (api/_bootstrap.php:210-231), `require_school_connected()`
 * and `token_school_id()` (lines 259-288, 381-387), and `deny_school_disconnected()`
 * (lines 355-364).
 *
 * THE OPEN-ENDPOINT SWITCH lives here too. `SCHOOL_API_V1_OPEN_ENDPOINTS` decides
 * how much of the device surface needs a bearer token:
 *
 *   allow  (default, the legacy)  every endpoint the legacy left open stays open
 *   reads  the endpoints that RETURN personal or biometric data need a token
 *   all    every endpoint the legacy left open needs a token
 *
 * A denial is the legacy's own 401 — the same `missing_token` / `invalid_token`
 * envelope require_auth() produces — so no client gets a message it has never seen.
 * What breaks at each level is in PORT.md §3.
 */
final class LegacyGuard
{
    public const OPEN_ALLOW = 'allow';
    public const OPEN_READS = 'reads';
    public const OPEN_ALL   = 'all';

    /** @var list<string> */
    private const SINGLE_SCHOOL_ROLES = ['admin', 'accountant', 'receptionist', 'teacher'];

    /** @param \Closure(): int $now unix seconds */
    public function __construct(
        private readonly SchoolStatusGate $gate,
        private readonly string $secret,
        private readonly \Closure $now,
        private readonly string $openPolicy = self::OPEN_ALLOW,
    ) {}

    public function now(): int
    {
        return (int) ($this->now)();
    }

    public function issue(array $claims, int $ttlSeconds): string
    {
        return LegacyJwt::encode($claims, $ttlSeconds, $this->secret, $this->now());
    }

    public function decode(string $token): ?array
    {
        // An empty secret verifies nothing. The boot refuses an empty required
        // variable, and this is the second line of the same refusal.
        if ($this->secret === '') {
            return null;
        }

        return LegacyJwt::decode($token, $this->secret, $this->now());
    }

    /**
     * `require_auth()`: a valid, unexpired ACCESS token of a school that is not
     * suspended. Returns the claims, or the reply that ends the request.
     *
     * @return array<string, mixed>|LegacyReply
     */
    public function requireAuth(LegacyCall $call): array|LegacyReply
    {
        $token = $call->bearerToken();
        if ($token === null) {
            return LegacyReply::error(401, 'Jeton d’autorisation manquant.', 'missing_token');
        }

        $payload = $this->decode($token);
        if ($payload === null) {
            return LegacyReply::error(401, 'Session expirée ou invalide.', 'invalid_token');
        }

        if (($payload['typ'] ?? 'access') !== 'access') {
            return LegacyReply::error(401, 'Type de jeton invalide.', 'invalid_token_type');
        }

        $denied = $this->tenantGate((string) ($payload['role'] ?? ''), (string) ($payload['sub'] ?? ''));

        return $denied ?? $payload;
    }

    /**
     * `require_school_connected()` for the roles that belong to one school.
     * Null means "let it through": a parent (gated per child instead), the super
     * admin, an unknown role, an unresolvable school, or an active school.
     */
    public function tenantGate(string $role, string $sub): ?LegacyReply
    {
        $role = strtolower(trim($role));
        if ($sub === '' || !in_array($role, self::SINGLE_SCHOOL_ROLES, true)) {
            return null;
        }

        $row = $this->gate->schoolRowFor($role, $sub);
        if ($row === null || !SchoolStatus::isDisconnected($row['status'] ?? null)) {
            return null;
        }

        return LegacyReply::json($this->disconnected($row, 'session'), 403);
    }

    /**
     * The per-child gate of a parent's student endpoints
     * (`require_student_school_connected()`, api/_bootstrap.php:399-404).
     *
     * @param array<string, mixed>|null $school the school row, or null
     */
    public function studentSchoolGate(?array $school): ?LegacyReply
    {
        if ($school === null || !SchoolStatus::isDisconnected($school['status'] ?? null)) {
            return null;
        }

        return LegacyReply::json($this->disconnected($school, 'student'), 403);
    }

    /**
     * For an endpoint the legacy left open. Returns null when the request may
     * proceed without a token, or the reply that refuses it.
     *
     * @param bool $returnsData true when the endpoint answers with personal,
     *                          roster or biometric data (the `reads` level)
     */
    public function openEndpoint(LegacyCall $call, bool $returnsData): ?LegacyReply
    {
        // An unknown value demands a token: a typo in the switch must close the
        // device surface, not open it.
        $needsToken = match ($this->openPolicy) {
            self::OPEN_ALLOW => false,
            self::OPEN_READS => $returnsData,
            default          => true,
        };

        if (!$needsToken) {
            return null;
        }

        $auth = $this->requireAuth($call);

        return $auth instanceof LegacyReply ? $auth : null;
    }

    /** @param array<string, mixed> $school */
    private function disconnected(array $school, string $scope): array
    {
        $message = $scope === 'student'
            ? DisconnectionNotice::MESSAGE_STUDENT
            : DisconnectionNotice::MESSAGE_SESSION;

        return array_merge([
            'error'   => 'school_disconnected',
            'code'    => 'school_disconnected',
            'scope'   => $scope,
            'message' => $message,
        ], DisconnectionNotice::payload($school));
    }
}
