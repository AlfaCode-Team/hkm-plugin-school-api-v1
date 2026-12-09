<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Domain\Access;

/**
 * Who may read a school's device-side data: the fingerprint templates the
 * school-PC gateway polls for, and the day's attendance log.
 *
 * The legacy checks that `school_id` is PRESENT and then answers. Its own
 * comments are explicit that the school PC "identifies itself by school_id"
 * (api/stock_signature_pending.php:6-9): a school id is not a secret, so the
 * legacy's gate for a biometric roster is the knowledge of a string.
 *
 * This port requires a bearer token whose role is in `$roles` AND whose `sub`
 * IS the school being asked for. Admin, accountant and receptionist tokens carry
 * the school id as `sub` (see AdminService::adminSchool()), so this is a school
 * binding, not a role alone: a valid admin token of school A is refused for
 * school B.
 */
final class DeviceReadAccess
{
    public const ALLOWED = 'allowed';
    public const DENIED  = 'denied';

    /** @param list<string> $roles the roles this endpoint admits */
    public static function forStaff(string $role, string $sub, string $schoolId, array $roles): string
    {
        $role = strtolower(trim($role));

        if ($sub === '' || $schoolId === '' || !in_array($role, $roles, true)) {
            return self::DENIED;
        }

        return $sub === $schoolId ? self::ALLOWED : self::DENIED;
    }
}
