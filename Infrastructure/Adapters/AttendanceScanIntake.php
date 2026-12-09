<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Infrastructure\Adapters;

use Plugins\SchoolApiV1\Application\Contracts\ScanIntake;
use Plugins\SchoolApiV1\Application\Support\LegacyRefusal;
use Plugins\SchoolAttendance\API\Contracts\SchoolAttendanceContract;
use Plugins\SchoolAttendance\API\DTO\RecordScanCommand;
use Plugins\SchoolAttendance\API\Exceptions\AttendanceRefused;

/**
 * The real scan intake: `school.attendance` records the scan.
 *
 * The mapping is one-to-one on the facts the legacy returned:
 *   accepted        ← ScanReceipt::$accepted   (api/save_attendance.php:238 vs :247)
 *   message         ← ScanReceipt::$message    (the sibling's French sentence)
 *   linked_recorded ← ScanReceipt::$linkedRecorded (api/save_attendance.php:235, :242)
 *
 * What the mapping does NOT carry, and PORT.md §6 names each:
 *   - the sibling's own refusal is translated to LegacyRefusal, so no
 *     Plugins\SchoolAttendance\… exception leaves this class;
 *   - the sibling's clock window (ScanWindow) refuses timestamps the legacy
 *     stored. That is a behaviour change this adapter inherits and does not hide;
 *   - whether the sibling sends the parent push the legacy sent
 *     (api/save_attendance.php:207-233) is the sibling's decision, not this port's.
 *
 * Bound only when `school.attendance` resolves (see Provider).
 */
final readonly class AttendanceScanIntake implements ScanIntake
{
    public function __construct(private SchoolAttendanceContract $attendance) {}

    public function record(string $personId, string $timestamp, string $machineIp): array
    {
        try {
            $receipt = $this->attendance->recordScan(new RecordScanCommand(
                personId:   $personId,
                timestamp:  $timestamp,
                machineIp:  $machineIp,
            ));
        } catch (AttendanceRefused $e) {
            throw new LegacyRefusal($e->getMessage(), 0, $e);
        }

        return [
            'accepted'        => $receipt->accepted,
            'message'         => $receipt->message,
            'linked_recorded' => $receipt->linkedRecorded,
        ];
    }
}
