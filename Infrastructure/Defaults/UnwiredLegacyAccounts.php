<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Infrastructure\Defaults;

use Plugins\SchoolApiV1\Application\Contracts\LegacyAccounts;
use Plugins\SchoolApiV1\Application\Support\LegacyUnavailable;

/**
 * The account port with no adapter bound. FAILS CLOSED for sign-in.
 *
 * Every authenticate* answers null, which the services render as the legacy's
 * own 401 ("Identifiants invalides" / "Email ou mot de passe incorrect."). So a
 * deployment that has not written its adapter cannot be signed into, and cannot
 * be signed into by accident.
 *
 * familyAccount() answers null: refresh then answers `account_not_found`, the
 * legacy's message for a family row that does not exist (api/auth/refresh.php:73-75).
 *
 * The device-token writes throw, so a push token is never reported stored.
 */
final class UnwiredLegacyAccounts implements LegacyAccounts
{
    public function authenticateAny(string $identifier, string $password): ?array
    {
        return null;
    }

    public function authenticateParent(string $identifier, string $password): ?array
    {
        return null;
    }

    public function familyAccount(string $familyId): ?array
    {
        return null;
    }

    public function principalIdentity(string $role, string $sub): ?array
    {
        return null;
    }

    public function clearDeviceToken(string $familyId): int
    {
        throw LegacyUnavailable::for(LegacyAccounts::class, 'clearDeviceToken');
    }

    public function registerDeviceToken(string $familyId, string $token, string $platform): int
    {
        throw LegacyUnavailable::for(LegacyAccounts::class, 'registerDeviceToken');
    }
}
