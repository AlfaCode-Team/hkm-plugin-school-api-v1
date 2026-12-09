<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Application\Contracts;

/**
 * School-level reads: the school's own row, its rates and privacy switches, the
 * class list with its times, presence by day, and the admin dashboard counts.
 *
 * SIBLING COVERAGE, STATED PLAINLY. `school.directory` publishes the school's
 * identity (`profile()`), its privacy switches (`privacy()`, `setPrivacy()`) and
 * `verifyPin()`; those are the only school-level facts with a published contract.
 * Its `profile()` needs a kernel Identity, which a legacy bearer token does not
 * carry, so an adapter over it is the project's to write (see SchoolStatusGate).
 * `school.classes` publishes the catalogue, not a class-with-times row; the
 * `arrival_times` table, the rates and the presence counts have no sibling.
 *
 * ── Unwired default ──────────────────────────────────────────────────────────
 * {@see \Plugins\SchoolApiV1\Infrastructure\Defaults\UnwiredSchoolRecords}: reads
 * answer the legacy's value over EMPTY tables (no class, zero counts, the
 * default rates 2800 CDF / 3700 UGX that school_rates() falls back to, and the
 * 'active' privacy default). Nothing here is a write.
 */
interface SchoolRecords
{
    /**
     * The `schools` row, every column the legacy reads, PLUS `created_at_iso`:
     * the instant `created_at` denotes, as an ISO-8601 UTC string. The database
     * session zone is the adapter's to read, so the conversion is done there
     * (api/admin/dashboard.php:86 and admin_iso() in api/admin/_admin.php:29-38).
     *
     * @return array<string, mixed>|null
     */
    public function schoolRow(string $schoolId): ?array;

    /**
     * Whether a file exists under the served assets root, e.g.
     * `uploads/profile/Mini/<name>`. The legacy uses is_file() on its own disk
     * (api/student/_student_repo.php:154-157); a port has no such disk, so the
     * adapter answers for the store it does have.
     */
    public function assetExists(string $relativeFromAssets): bool;

    /** @return array{USD: float, CDF: float, UGX: float} */
    public function rates(string $schoolId): array;

    /** @return array{student_scores: string, mobile_payment: string} */
    public function privacy(string $schoolId): array;

    /**
     * The school's classes with the arrival and departure times and the
     * last-modified stamp already matched onto each (the wire rows of
     * api/get_classes.php:21-98). Empty when the school has no class.
     *
     * @return list<array<string, mixed>>
     */
    public function classesWithTimes(string $schoolId): array;

    /**
     * Per-day presence over an inclusive date range, for the admin's weekly
     * chart: how many active students were scanned on each day, and how many of
     * those arrived after their class's expected time. Days absent from the
     * answer count as zero.
     *
     * @return array{total: int, days: array<string, array{present: int, late: int}>}
     */
    public function presenceCounts(string $schoolId, string $from, string $to): array;

    /**
     * The admin dashboard's cards, counted the way admin_dash.php counts them
     * (api/admin/dashboard.php:40-47, :66-67).
     *
     * @return array{students: int, teachers: int, staff: int, parents: int, documents: int, classes: int, pendingExpenses: int}
     */
    public function dashboardCounts(string $schoolId): array;

    /**
     * Today's exchange-rate line for the admin's top bar, as
     * accounter/_rates_lib.php `tauxEtatDuJour()` returns it. Null when the
     * accounter module is absent on this database (the legacy then omits `rate`).
     *
     * @return array{jour: string, defini: bool, rates: array{CDF: float, UGX: float}, par: ?string, source: ?string}|null
     */
    public function exchangeRate(string $schoolId): ?array;
}
