<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Application\Contracts;

/**
 * Credentials and parent accounts, as the legacy login and refresh read them.
 *
 * NO SIBLING PUBLISHES A PASSWORD CHECK. `school.people` withholds every
 * password and PIN by design (its contract says so), and no other plugin in the
 * family owns the `families`, `teachers.login_password` or `staff.pass_hash`
 * columns. So this is a port the project must bind, and the default fails
 * closed: every sign-in is refused with the legacy's own 401.
 *
 * Every row returned is the legacy shape, keys named as the legacy names them.
 *
 * ── Unwired default ──────────────────────────────────────────────────────────
 * {@see \Plugins\SchoolApiV1\Infrastructure\Defaults\UnwiredLegacyAccounts}:
 * authenticate* answer null (the legacy's "no such account" branch), the family
 * lookup answers null (refresh then answers `account_not_found`, the legacy's
 * own message for a missing family), and the device-token writes THROW.
 */
interface LegacyAccounts
{
    /**
     * Staff, school admin, teacher, super admin and parent-by-phone, in the
     * order api_login.php:45-144 tries them. Returns
     *   ['role' => 'super_admin'|'admin'|'teacher'|'accountant'|'receptionist'|'parent',
     *    'user_id' => string]
     * or ['role' => 'unknown_staff'] when a staff row matched the password but its
     * role is none the legacy recognises (api_login.php:100-105 refuses that case
     * with 403), or null when nothing matched.
     *
     * @return array{role: string, user_id?: string}|null
     */
    public function authenticateAny(string $identifier, string $password): ?array;

    /**
     * Parent sign-in only, as api/auth/login.php:39-84 matches it: email compared
     * case-insensitively, phone compared after stripping non-digits, then a
     * unique suffix match. Returns the family row with `student_ids` (the
     * children reachable by the same email or phone), or null when the password
     * does not verify. A disactivated account is RETURNED, and the caller refuses
     * it, because the legacy checks the password first.
     *
     * @return array{family_id: string, status: ?string, parent_name: ?string, parent_email: ?string, school_id: ?string, student_ids: list<string>}|null
     */
    public function authenticateParent(string $identifier, string $password): ?array;

    /**
     * A family row, for refresh, presence and the notification token. Returns
     * `family_id, status, parent_name, parent_email, school_id`, or null.
     *
     * @return array{family_id: string, status: ?string, parent_name: ?string, parent_email: ?string, school_id: ?string}|null
     */
    public function familyAccount(string $familyId): ?array;

    /**
     * The display identity of a teacher or a super admin, for the presence block
     * (api/presence/me.php:48-62): `name` (the teacher's full name, or the super
     * admin's full name) and `school_id` (a teacher's school; null otherwise).
     * Null when no such row exists.
     *
     * @return array{name: ?string, school_id: ?string}|null
     */
    public function principalIdentity(string $role, string $sub): ?array;

    /** Clears the device token on every row of this parent's family. Rows touched. */
    public function clearDeviceToken(string $familyId): int;

    /** Stores the token and platform on every row of this parent's family. Rows touched. */
    public function registerDeviceToken(string $familyId, string $token, string $platform): int;
}
