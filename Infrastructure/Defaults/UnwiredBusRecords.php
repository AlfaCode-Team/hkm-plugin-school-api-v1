<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Infrastructure\Defaults;

use Plugins\SchoolApiV1\Application\Contracts\BusRecords;

/**
 * Transport state with no adapter bound: every child reads as NOT_ENROLLED and
 * no event exists. That is the legacy's answer over empty bus tables
 * (api/bus_scan.php:73-80). It is also a misleading answer for a child who IS
 * enrolled, and PORT.md §5 lists it first among the defaults a project must
 * replace before a parent app relies on bus_scan.php.
 */
final class UnwiredBusRecords implements BusRecords
{
    public function passengerOf(string $schoolId, string $studentId): ?array
    {
        return null;
    }

    public function eventsToday(string $schoolId, string $uid): array
    {
        return [];
    }
}
