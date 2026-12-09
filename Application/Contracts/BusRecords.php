<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Application\Contracts;

/**
 * A child's school-transport state, as the parent's phone shows it.
 *
 * No sibling answers this. `school.transport` publishes the driver's run
 * contract (scan, openRun, tickStop …), which records what a driver saw; it has
 * no per-pupil "is this child on the bus" read, and the legacy answers that from
 * `bus_passengers` and `bus_scan_events`, which only the legacy writes.
 *
 * ── Unwired default: MISLEADING, and PORT.md §5 says so ─────────────────────────
 * Answers "not enrolled" (null) for every child. A parent whose child IS on the
 * bus is then told the child is not enrolled. The legacy answers the same way
 * for an empty table, so this is the legacy's own empty answer, and it is still
 * the one a parent is least able to check. The adapter is the fix.
 */
interface BusRecords
{
    /**
     * The child's passenger row joined to its route: `u_id, pickup_point,
     * direction, active, route_name, plate, departure_time, return_time`. Null
     * when the child is not on any route at this school.
     *
     * @return array<string, mixed>|null
     */
    public function passengerOf(string $schoolId, string $studentId): ?array;

    /**
     * Today's scan events of one passenger, oldest first: `event, scanned_at,
     * source, direction`.
     *
     * @return list<array<string, mixed>>
     */
    public function eventsToday(string $schoolId, string $uid): array;
}
