<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Application\Contracts;

/**
 * The ElimuGateway desktop client and the school-PC endpoints: enrolment, the
 * arrival-time setting, sync bookkeeping, and the rosters the gateway reads.
 *
 * No sibling owns the `users` table, the fingerprint templates, or the
 * `arrival_times` writes from the gateway. `school.attendance` owns the scan
 * path (see ScanIntake) but not enrolment. Nothing in these methods returns a
 * fingerprint template to a caller who did not write it, except the two
 * roster reads, which are the legacy's behaviour and are flagged in PORT.md §4.
 *
 * Reads answer the legacy's empty value; writes throw LegacyUnavailable.
 */
interface DeviceRecords
{
    /**
     * @return array{arrival_time: ?string, departure_time: ?string, last_modified: ?string}
     */
    public function saveArrivalTimes(string $schoolId, string $type, string $referenceId, ?string $arrival, ?string $departure): array;

    public function saveFingerprint(string $userId, string $template): void;

    public function saveEnrolment(string $userId, string $schoolId, string $classroom, string $leftThumb, string $rightThumb): void;

    /** @param list<string> $userIds Rows touched. */
    public function markSynced(string $schoolId, string $machineIp, array $userIds): int;

    /**
     * The attendance log rows written since `$since` on `$day`, already in the
     * wire shape of api/get_students.php:91-98.
     *
     * @return list<array<string, mixed>>
     */
    public function scanLogsSince(string $since, string $day): array;

    /**
     * Enrolled students of one class: the rows api.php `get_students` returns,
     * one per student, in the legacy's column order.
     *
     * @return list<array<string, mixed>>
     */
    public function enrolledStudents(string $schoolId, string $class): array;

    /**
     * The staff roster the gateway reads (api.php `get_teachers_staff`).
     *
     * @return list<array<string, mixed>>
     */
    public function staffRoster(string $schoolId): array;

    /**
     * Distinct class names of the school's students (api.php `get_classes`).
     *
     * @return list<string>
     */
    public function classNames(string $schoolId): array;
}
