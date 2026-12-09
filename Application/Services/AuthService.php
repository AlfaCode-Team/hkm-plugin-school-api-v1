<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Application\Services;

use Plugins\SchoolApiV1\Application\Contracts\LegacyAccounts;
use Plugins\SchoolApiV1\Application\Support\LegacyCall;
use Plugins\SchoolApiV1\Application\Support\LegacyReply;
use Plugins\SchoolApiV1\Domain\Session\LegacyJwt;

/**
 * Sign-in, sign-out and token refresh.
 *
 * Mirrors `api_login.php` (the staff and all-role sign-in), `api/auth/login.php`
 * (the parent sign-in), `api/auth/logout.php` and `api/auth/refresh.php`.
 *
 * The four endpoints share one token shape (api/_bootstrap.php:139-179). Every
 * token issued here verifies in the legacy and the reverse, which is the point:
 * a phone signed in before cutover stays signed in after it.
 *
 * Failure order is the legacy's, and it matters: a wrong password on a
 * disactivated account is `invalid_credentials`, because the legacy checks the
 * password before the status.
 */
final class AuthService
{
    /** `ELIMU_ACCESS_TTL`, api/_bootstrap.php:48. */
    public const ACCESS_TTL = 60 * 60;

    /** `ELIMU_REFRESH_TTL`, api/_bootstrap.php:49. */
    public const REFRESH_TTL = 60 * 60 * 24 * 30;

    public function __construct(
        private readonly LegacyAccounts $accounts,
        private readonly LegacyGuard $guard,
    ) {}

    /** api_login.php — POST { identifier, password }. */
    public function apiLogin(LegacyCall $call): LegacyReply
    {
        if (!$call->isMethod('POST')) {
            return LegacyReply::error(405, 'Méthode non autorisée.', 'method_not_allowed');
        }

        $identifier = trim(LegacyCall::str($call->body('identifier') ?? ''));
        $password   = LegacyCall::str($call->body('password') ?? '');

        if ($identifier === '' || $password === '') {
            return LegacyReply::error(400, 'Identifiant et mot de passe requis.', 'missing_credentials');
        }

        try {
            $principal = $this->accounts->authenticateAny($identifier, $password);
        } catch (\Throwable) {
            return self::internal();
        }

        if ($principal === null) {
            return LegacyReply::error(401, 'Identifiants invalides', 'invalid_credentials');
        }

        if (($principal['role'] ?? '') === 'unknown_staff') {
            return LegacyReply::error(
                403,
                "Rôle du personnel non reconnu. Contactez l'administrateur.",
                'unknown_staff_role',
            );
        }

        $role   = (string) ($principal['role'] ?? '');
        $userId = (string) ($principal['user_id'] ?? '');
        if ($role === '' || $userId === '') {
            return LegacyReply::error(401, 'Identifiants invalides', 'invalid_credentials');
        }

        $denied = $this->guard->tenantGate($role, $userId);
        if ($denied !== null) {
            return $denied;
        }

        return LegacyReply::json([
            'accessToken'  => $this->guard->issue(['sub' => $userId, 'typ' => 'access', 'role' => $role], self::ACCESS_TTL),
            'refreshToken' => $this->guard->issue(['sub' => $userId, 'typ' => 'refresh', 'role' => $role], self::REFRESH_TTL),
            'user'         => [
                'id'             => $userId,
                'email_or_phone' => $identifier,
                'role'           => $role,
            ],
        ]);
    }

    /** api/auth/login.php — POST { email | identifier | username, password }. */
    public function parentLogin(LegacyCall $call): LegacyReply
    {
        if (!$call->isMethod('POST')) {
            return LegacyReply::error(405, 'Méthode non autorisée.', 'method_not_allowed');
        }

        $identifier = trim(LegacyCall::str(
            $call->body('email') ?? $call->body('identifier') ?? $call->body('username') ?? '',
        ));
        $password = LegacyCall::str($call->body('password') ?? '');

        if ($identifier === '' || $password === '') {
            return LegacyReply::error(400, 'Email et mot de passe requis.', 'missing_credentials');
        }

        try {
            $row = $this->accounts->authenticateParent($identifier, $password);
        } catch (\Throwable) {
            return self::internal();
        }

        if ($row === null) {
            return LegacyReply::error(401, 'Email ou mot de passe incorrect.', 'invalid_credentials');
        }

        if (strtolower(trim((string) ($row['status'] ?? ''))) === 'disactivated') {
            return LegacyReply::error(401, 'Ce compte est désactivé. Contactez votre école.', 'account_disactivated');
        }

        // No school gate here, on purpose: a parent's children may sit at several
        // schools. The suspension surfaces per child (StudentService).
        $familyId = (string) $row['family_id'];
        $schoolId = (string) ($row['school_id'] ?? '');
        $email    = (string) ($row['parent_email'] ?? '');
        $name     = (string) ($row['parent_name'] ?? '');

        $now = $this->guard->now();

        return LegacyReply::json([
            'accessToken'  => $this->guard->issue([
                'sub'       => $familyId,
                'typ'       => 'access',
                'role'      => 'family',
                'school_id' => $schoolId,
                'name'      => $name,
                'email'     => $email,
            ], self::ACCESS_TTL),
            'refreshToken' => $this->guard->issue(['sub' => $familyId, 'typ' => 'refresh', 'role' => 'family'], self::REFRESH_TTL),
            'expiresIn'    => self::ACCESS_TTL,
            'expiresAt'    => $now + self::ACCESS_TTL,
            'user'         => [
                'id'         => $familyId,
                'role'       => 'family',
                'fullName'   => $name,
                'email'      => $email,
                'schoolId'   => $schoolId,
                'studentIds' => array_values(array_map('strval', (array) ($row['student_ids'] ?? []))),
            ],
        ]);
    }

    /** api/auth/logout.php — POST, bearer. Clears the family's device token. */
    public function logout(LegacyCall $call): LegacyReply
    {
        if (!$call->isMethod('POST')) {
            return LegacyReply::error(405, 'Méthode non autorisée.', 'method_not_allowed');
        }

        $auth = $this->guard->requireAuth($call);
        if ($auth instanceof LegacyReply) {
            return $auth;
        }

        try {
            $this->accounts->clearDeviceToken((string) ($auth['sub'] ?? ''));
        } catch (\Throwable) {
            return self::internal();
        }

        return LegacyReply::json(['success' => true]);
    }

    /** api/auth/refresh.php — POST { refreshToken | refresh_token }. */
    public function refresh(LegacyCall $call): LegacyReply
    {
        if (!$call->isMethod('POST')) {
            return LegacyReply::error(405, 'Méthode non autorisée.', 'method_not_allowed');
        }

        $refreshToken = trim(LegacyCall::str(
            $call->body('refreshToken') ?? $call->body('refresh_token') ?? '',
        ));
        if ($refreshToken === '') {
            return LegacyReply::error(400, 'Jeton de rafraîchissement manquant.', 'missing_refresh_token');
        }

        $payload = $this->guard->decode($refreshToken);
        if ($payload === null) {
            return LegacyReply::error(401, 'Session expirée ou invalide.', 'invalid_refresh_token');
        }
        if (($payload['typ'] ?? '') !== 'refresh') {
            return LegacyReply::error(401, 'Type de jeton invalide.', 'invalid_token_type');
        }

        $sub  = (string) ($payload['sub'] ?? '');
        $role = (string) ($payload['role'] ?? 'family');
        if ($sub === '') {
            return LegacyReply::error(401, 'Jeton invalide.', 'invalid_refresh_token');
        }

        // The refresh token lives 30 days: without this gate a suspended school's
        // phone could keep renewing its way back in for a month.
        $isParent = in_array($role, ['family', 'parent'], true);
        $denied   = $this->guard->tenantGate($role, $sub);
        if ($denied !== null) {
            return $denied;
        }

        $accessClaims = ['sub' => $sub, 'typ' => 'access', 'role' => $role];

        if ($isParent) {
            try {
                $row = $this->accounts->familyAccount($sub);
            } catch (\Throwable) {
                return self::internal();
            }
            if ($row === null) {
                return LegacyReply::error(401, 'Compte introuvable.', 'account_not_found');
            }
            if (strtolower(trim((string) ($row['status'] ?? ''))) === 'disactivated') {
                return LegacyReply::error(401, 'Ce compte est désactivé.', 'account_disactivated');
            }

            $accessClaims['school_id'] = (string) ($row['school_id'] ?? '');
            $accessClaims['name']      = (string) ($row['parent_name'] ?? '');
            $accessClaims['email']     = (string) ($row['parent_email'] ?? '');
        }

        $now = $this->guard->now();

        return LegacyReply::json([
            'accessToken'  => $this->guard->issue($accessClaims, self::ACCESS_TTL),
            'refreshToken' => $this->guard->issue(['sub' => $sub, 'typ' => 'refresh', 'role' => $role], self::REFRESH_TTL),
            'expiresIn'    => self::ACCESS_TTL,
            'expiresAt'    => $now + self::ACCESS_TTL,
        ]);
    }

    public static function internal(): LegacyReply
    {
        return LegacyReply::error(500, 'Erreur interne du serveur.', 'internal_error');
    }
}
