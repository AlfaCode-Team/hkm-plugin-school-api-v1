<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Infrastructure\Defaults;

use Plugins\SchoolApiV1\Application\Contracts\DeviceRecords;
use Plugins\SchoolApiV1\Application\Support\LegacyUnavailable;

/**
 * The gateway's data with no adapter bound. Reads answer an empty roster or an
 * empty log, which is what the legacy returns for a school with no students
 * (api.php, get_students.php). Every write THROWS: an enrolment or an arrival
 * time that was not stored must not be acknowledged, because the gateway drops
 * its local copy on success.
 */
final class UnwiredDeviceRecords implements DeviceRecords
{
    public function saveArrivalTimes(string $schoolId, string $type, string $referenceId, ?string $arrival, ?string $departure): array
    {
        throw LegacyUnavailable::for(DeviceRecords::class, 'saveArrivalTimes');
    }

    public function saveFingerprint(string $userId, string $template): void
    {
        throw LegacyUnavailable::for(DeviceRecords::class, 'saveFingerprint');
    }

    public function saveEnrolment(string $userId, string $schoolId, string $classroom, string $leftThumb, string $rightThumb): void
    {
        throw LegacyUnavailable::for(DeviceRecords::class, 'saveEnrolment');
    }

    public function markSynced(string $schoolId, string $machineIp, array $userIds): int
    {
        throw LegacyUnavailable::for(DeviceRecords::class, 'markSynced');
    }

    public function scanLogsSince(string $since, string $day): array
    {
        return [];
    }

    public function enrolledStudents(string $schoolId, string $class): array
    {
        return [];
    }

    public function staffRoster(string $schoolId): array
    {
        return [];
    }

    public function classNames(string $schoolId): array
    {
        return [];
    }
}
