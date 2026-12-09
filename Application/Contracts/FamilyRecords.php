<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Application\Contracts;

/**
 * The parent-facing read model: a family's children, one child's file, and the
 * school-side facts about that child.
 *
 * WHY A PORT AND NOT THE SIBLINGS. `school.people` answers "who is this pupil",
 * but the legacy ownership rule is the PARENT'S `family_id` on the student row,
 * and no sibling publishes a family-to-pupil link. The attendance, grading, fees,
 * bulletin and feed sibling contracts each answer one slice of the profile, but
 * their DTOs do not carry the legacy's fields or its lifecycle filter, so every
 * slice is still a translation the project must write. Until it does, this port
 * answers.
 *
 * The composite methods (today, weekly, classScores, monthTracker …) return the
 * legacy's OWN fragment, key for key, as api/student/_student_repo.php builds it.
 * The rules that compute them (presence colours, the Sept-to-Aug year, the
 * accountant's month split) belong to the sibling that owns them; the port must
 * not re-derive them, so the port's job is to carry them unchanged.
 *
 * ── Unwired default ──────────────────────────────────────────────────────────
 * {@see \Plugins\SchoolApiV1\Infrastructure\Defaults\UnwiredFamilyRecords}: every
 * read answers the value the legacy computes over EMPTY tables (for example
 * `today()` answers `Absent`, `weekly()` answers seven absent days, and the
 * month tracker answers ten unpaid months), or null / []. `requestDelay()` is a
 * WRITE and THROWS {@see \Plugins\SchoolApiV1\Application\Support\LegacyUnavailable}
 * instead, so the parent is never told a request was filed when it was not.
 */
interface FamilyRecords
{
    /**
     * The family's children, RAW: `students.*` plus `_school_name` and
     * `_school_status` and `_school_logo`, lifecycle filtered, active records
     * first (api/student/children.php:35-42, api/student/chat_contacts.php). The
     * wire mapping is the service's.
     *
     * @return list<array<string, mixed>>
     */
    public function childrenOf(string $familyId): array;

    /**
     * The student row, lifecycle filtered (`status NOT IN ('left','deleted')`),
     * active record preferred (api/student/_student_repo.php:78-83). Ownership is NOT checked
     * here; the caller decides with {@see \Plugins\SchoolApiV1\Domain\Access\StudentVisibility}.
     *
     * @return array<string, mixed>|null
     */
    public function studentRow(string $studentId): ?array;

    /** @return array<string, mixed>|null the `families` row for this family in this school */
    public function familyRow(string $familyId, string $schoolId): ?array;

    /** @return array{label: string, arrival: ?string, expectedArrival: ?string, expectedDeparture: ?string, color: string} */
    public function today(string $studentId, string $schoolId, string $class): array;

    /** @return array{presences: int, absences: int, retards: int} */
    public function attendanceCounts(string $studentId, string $schoolId, string $class): array;

    /** @return array{points: list<array<string, mixed>>, presentCount: int, absentCount: int, retardCount: int, rate: int} */
    public function weekly(string $studentId, string $schoolId): array;

    /** @return array{classBlocks: list<array<string, mixed>>, overallAverage: int} */
    public function classScores(string $studentId, string $class, string $schoolId): array;

    /** @return list<array<string, mixed>> RAW approved posts (post_id, text_content, image_name, created_at, school_name, school_logo), newest first, at most 15 */
    public function feed(string $studentId): array;

    /** @return array<string, mixed>|null RAW latest delay row (amount_usd, expiry_date, reason, status, time_inserted) */
    public function delay(string $studentId): ?array;

    /** @return list<array<string, mixed>> RAW delay rows of the family (id, student_id, student_name, class_name, school_id, amount_usd, expiry_date, reason, status, time_inserted), newest first */
    public function delaysOf(string $familyId): array;

    /**
     * One pending delay per selected child that belongs to the family. A child
     * that already has a pending one is skipped by name. Null when none of the
     * selected children belongs to the family (the legacy's `no_valid_student`).
     *
     * @param list<string> $studentIds
     * @return array{inserted: int, skipped: list<string>}|null
     */
    public function requestDelay(string $familyId, array $studentIds, float $amount, string $expiry, string $reason): ?array;

    /** @return list<array<string, mixed>> RAW payments (payment_id, payment_date, time_inserted, motife, payment, balance, currency, school_year), newest first, archived ones excluded */
    public function receipts(string $studentId): array;

    /** @return array{feeType: string, schoolYear: string, yearLabel: string, months: list<array<string, mixed>>} */
    public function monthTracker(string $studentId, string $schoolId): array;

    /** @return list<array<string, mixed>> RAW shared report cards (id, class_level, period, pdf_path, academic_year, shared_by, shared_at, is_opened), newest first */
    public function bulletins(string $studentId): array;
}
