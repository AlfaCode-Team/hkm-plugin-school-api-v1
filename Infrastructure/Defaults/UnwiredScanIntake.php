<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Infrastructure\Defaults;

use Plugins\SchoolApiV1\Application\Contracts\ScanIntake;
use Plugins\SchoolApiV1\Application\Support\LegacyUnavailable;

/**
 * Scan intake with no `school.attendance` adapter bound. THROWS, and the service
 * answers the legacy's 500 `{status: "error"}` envelope. The device then keeps
 * the scan in its SQLite queue (api/save_attendance.php:250-254) and retries it
 * later. It never answers success for a scan that was not recorded.
 */
final class UnwiredScanIntake implements ScanIntake
{
    public function record(string $personId, string $timestamp, string $machineIp): array
    {
        throw LegacyUnavailable::for(ScanIntake::class, 'record');
    }
}
