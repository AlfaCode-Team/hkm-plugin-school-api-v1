<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Infrastructure\Defaults;

use Plugins\SchoolApiV1\Application\Contracts\FamilyRecords;
use Plugins\SchoolApiV1\Application\Support\LegacyUnavailable;

/**
 * The parent-facing read model with no adapter bound.
 *
 * Each read answers what the legacy computes over EMPTY tables, so a parent
 * screen shows "no data" and never a fabricated figure:
 *   - no children, no student row, no family row        → [] / null
 *   - today()          → `Absent`, colour #dc2626       (api/student/_student_repo.php:190-240)
 *   - attendanceCounts → zeros                          (api/student/_student_repo.php:243-290)
 *   - weekly()         → seven absent days, rate 0      (api/student/_student_repo.php:293-341)
 *   - classScores()    → no blocks, average 0           (api/student/_student_repo.php:439-504)
 *   - monthTracker()   → ten `unpaid` months            (api/student/_student_repo.php:834-895)
 *
 * monthTracker() repeats one fees rule here, the school-year split (September
 * starts a year; the tracked fee is `Minerval`). It is repeated only so that
 * the empty answer has the legacy's year and label. The fees adapter must own
 * that rule; this default is a stand-in, and PORT.md §5 lists it.
 *
 * requestDelay() is a write and THROWS.
 */
final class UnwiredFamilyRecords implements FamilyRecords
{
    public function childrenOf(string $familyId): array
    {
        return [];
    }

    public function studentRow(string $studentId): ?array
    {
        return null;
    }

    public function familyRow(string $familyId, string $schoolId): ?array
    {
        return null;
    }

    public function today(string $studentId, string $schoolId, string $class): array
    {
        return [
            'label'             => 'Absent',
            'arrival'           => null,
            'expectedArrival'   => null,
            'expectedDeparture' => null,
            'color'             => '#dc2626',
        ];
    }

    public function attendanceCounts(string $studentId, string $schoolId, string $class): array
    {
        return ['presences' => 0, 'absences' => 0, 'retards' => 0];
    }

    public function weekly(string $studentId, string $schoolId): array
    {
        // api/student/_student_repo.php:293-341 — the seven days ending today, oldest first.
        $labels = ['L', 'M', 'M', 'J', 'V', 'S', 'D'];
        $points = [];
        for ($i = 6; $i >= 0; $i--) {
            $day      = new \DateTimeImmutable("-{$i} days");
            $points[] = [
                'label'   => $labels[(int) $day->format('N') - 1],
                'date'    => $day->format('Y-m-d'),
                'present' => false,
                'late'    => false,
            ];
        }

        return [
            'points'       => $points,
            'presentCount' => 0,
            'absentCount'  => 7,
            'retardCount'  => 0,
            'rate'         => 0,
        ];
    }

    public function classScores(string $studentId, string $class, string $schoolId): array
    {
        return ['classBlocks' => [], 'overallAverage' => 0];
    }

    public function feed(string $studentId): array
    {
        return [];
    }

    public function delay(string $studentId): ?array
    {
        return null;
    }

    public function delaysOf(string $familyId): array
    {
        return [];
    }

    public function requestDelay(string $familyId, array $studentIds, float $amount, string $expiry, string $reason): ?array
    {
        throw LegacyUnavailable::for(FamilyRecords::class, 'requestDelay');
    }

    public function receipts(string $studentId): array
    {
        return [];
    }

    public function monthTracker(string $studentId, string $schoolId): array
    {
        // api/student/_student_repo.php:834-895. The school year starts in September.
        $now  = new \DateTimeImmutable();
        $year = (int) $now->format('n') >= 9 ? (int) $now->format('Y') : (int) $now->format('Y') - 1;

        $months = [];
        foreach ([8, 9, 10, 11, 0, 1, 2, 3, 4, 5] as $month) {
            $months[] = ['month' => $month, 'status' => 'unpaid', 'remainingUsd' => null];
        }

        return [
            'feeType'    => 'Minerval',
            'schoolYear' => (string) $year,
            'yearLabel'  => $year . ' / ' . ($year + 1),
            'months'     => $months,
        ];
    }

    public function bulletins(string $studentId): array
    {
        return [];
    }
}
