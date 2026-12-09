<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Domain\Access;

/**
 * Who may read which student record, decided from the token's role and the
 * student row alone.
 *
 * The legacy (api/student/_student_repo.php:73-75) names three scopes and then
 * says "teacher / super_admin → read access by uniqid". This port does NOT
 * reproduce that last line:
 *
 *   parent / family          → the row's family_id must equal the token's sub
 *   admin / accountant /     → the row's school_id must equal the token's sub
 *   receptionist
 *   super_admin              → read access (the platform operator, by design)
 *   anything else            → NOT YOURS: teacher, an unnamed role, and an
 *                              empty role alike
 *
 * Deliberately stricter than the legacy for `teacher` and for unrecognised roles.
 * A teacher's legitimate scope is the classes they teach, and that mapping
 * (classes.teacher_id, api/student/_student_repo.php and the web session's
 * teacher_id at login_setups.php:389) is not reachable through any port this
 * module holds, so "any student in the database" is the only answer it could
 * give. Refusing is the defensible default; PORT.md §4.2 records the lockout
 * and the port that would restore a scoped teacher read.
 *
 * The lifecycle filter (`status NOT IN ('left','deleted')`) is NOT here. It is
 * applied by the port that fetches the row, because the legacy applies it in
 * SQL before any ownership check.
 */
final class StudentVisibility
{
    public const VISIBLE   = 'visible';
    public const NOT_YOURS = 'not_yours';

    /** @param array<string, mixed> $row the students row, as the port returned it */
    public static function forViewer(string $role, string $sub, array $row): string
    {
        if (in_array($role, ['parent', 'family'], true)) {
            return self::same($row['family_id'] ?? null, $sub);
        }

        if (in_array($role, ['admin', 'accountant', 'receptionist'], true)) {
            return self::same($row['school_id'] ?? null, $sub);
        }

        if ($role === 'super_admin') {
            return self::VISIBLE;
        }

        // teacher, an unknown role, and an empty role: refused.
        return self::NOT_YOURS;
    }

    /**
     * `family_id = :fid` never matches a NULL column or an empty id in SQL, so
     * neither matches here either.
     */
    private static function same(mixed $owned, string $sub): string
    {
        if ($sub === '' || $owned === null) {
            return self::NOT_YOURS;
        }

        return (string) $owned === $sub ? self::VISIBLE : self::NOT_YOURS;
    }
}
