<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Application\Contracts;

use Plugins\SchoolApiV1\Application\Support\LegacyRefusal;

/**
 * Records one scan a device reported. The one port in this module with a real
 * sibling answer: `school.attendance` publishes `recordScan()`.
 *
 * Returns the wire facts of api/save_attendance.php:238 and :247 — whether the
 * scan was accepted, the sibling's sentence for it, and how many linked accounts
 * the same scan was also recorded under.
 *
 * A REFUSAL is a LegacyRefusal, thrown by the adapter when the sibling refuses
 * the input (for example a timestamp outside its accepted window, which the
 * legacy stored without complaint). The service renders it as the legacy's own
 * 400 validation envelope, so the device keeps the scan.
 *
 * ── Unwired default ──────────────────────────────────────────────────────────
 * {@see \Plugins\SchoolApiV1\Infrastructure\Defaults\UnwiredScanIntake} THROWS
 * LegacyUnavailable. The service then answers the legacy's 500 envelope, which
 * is what the legacy answered on a database fault, and the device keeps the scan
 * in its queue — the legacy's own retry contract.
 */
interface ScanIntake
{
    /**
     * @return array{accepted: bool, message: string, linked_recorded: int}
     *
     * @throws LegacyRefusal the sibling refused the input
     */
    public function record(string $personId, string $timestamp, string $machineIp): array;
}
