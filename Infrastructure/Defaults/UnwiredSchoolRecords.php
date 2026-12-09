<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Infrastructure\Defaults;

use Plugins\SchoolApiV1\Application\Contracts\SchoolRecords;

/**
 * School-level reads with no adapter bound. Every value is the legacy's own
 * answer over an empty database:
 *   - rates()           → the fallback the legacy uses when a school has no row
 *                         (school_rates(), api/student/_student_repo.php:657-683): CDF 2800,
 *                         UGX 3700. These are the accountant's defaults, copied.
 *   - privacy()         → 'active' for both switches (_school_privacy_helper.php)
 *   - the counts        → zero, which is what the dashboard's own $count()
 *                         answers for a module that is not installed
 *                         (api/admin/dashboard.php:24-26)
 *   - exchangeRate()    → null: the dashboard then omits `rate`, as it does when
 *                         the accounter module is absent (api/admin/dashboard.php:61-63)
 *
 * Nothing here is a write.
 */
final class UnwiredSchoolRecords implements SchoolRecords
{
    public function schoolRow(string $schoolId): ?array
    {
        return null;
    }

    public function assetExists(string $relativeFromAssets): bool
    {
        // No asset store is bound, so no photo or logo is known to exist. The
        // legacy's own answer for a missing file is the same (a null URL).
        return false;
    }

    public function rates(string $schoolId): array
    {
        return ['USD' => 1.0, 'CDF' => 2800.0, 'UGX' => 3700.0];
    }

    public function privacy(string $schoolId): array
    {
        return ['student_scores' => 'active', 'mobile_payment' => 'active'];
    }

    public function classesWithTimes(string $schoolId): array
    {
        return [];
    }

    public function presenceCounts(string $schoolId, string $from, string $to): array
    {
        return ['total' => 0, 'days' => []];
    }

    public function dashboardCounts(string $schoolId): array
    {
        return [
            'students'        => 0,
            'teachers'        => 0,
            'staff'           => 0,
            'parents'         => 0,
            'documents'       => 0,
            'classes'         => 0,
            'pendingExpenses' => 0,
        ];
    }

    public function exchangeRate(string $schoolId): ?array
    {
        return null;
    }
}
