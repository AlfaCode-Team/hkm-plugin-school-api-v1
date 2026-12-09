<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Tests\Support;

use Plugins\SchoolApiV1\Application\Contracts\AdminRecords;
use Plugins\SchoolApiV1\Application\Contracts\BusRecords;
use Plugins\SchoolApiV1\Application\Contracts\DeviceRecords;
use Plugins\SchoolApiV1\Application\Contracts\FamilyNotifications;
use Plugins\SchoolApiV1\Application\Contracts\FamilyRecords;
use Plugins\SchoolApiV1\Application\Contracts\LegacyAccounts;
use Plugins\SchoolApiV1\Application\Contracts\ScanIntake;
use Plugins\SchoolApiV1\Application\Contracts\SchoolRecords;
use Plugins\SchoolApiV1\Application\Contracts\SchoolStatusGate;
use Plugins\SchoolApiV1\Application\Contracts\StockSignatures;
use Plugins\SchoolApiV1\Application\Support\LegacyRefusal;
use Plugins\SchoolApiV1\Application\Support\LegacyUnavailable;

/**
 * A scripted stand-in for every narrow port of the module, in ONE class.
 *
 * The ports' method names do not collide, so one object can answer all of them,
 * and {@see ModuleHarness} binds it under each port name. Every field is a plain
 * public value a test sets before the call; every WRITE is recorded in `$calls`,
 * so a test can assert what the port was asked to store, not only what came back.
 *
 * `$failReads` and `$unavailableWrites` make a named operation throw, which is how
 * a test reaches the failure branch of an endpoint.
 *
 * The defaults are the legacy's answers over an empty database, so a test that
 * sets nothing gets the same answer the Unwired defaults give. A test that wants a
 * populated school sets the fields it needs.
 */
final class FakeLegacy implements LegacyAccounts, FamilyNotifications, FamilyRecords, SchoolRecords, AdminRecords, DeviceRecords, StockSignatures, BusRecords, SchoolStatusGate, ScanIntake
{
    /** @var list<array{0: string, 1: array<int|string, mixed>}> */
    public array $calls = [];

    /** @var list<string> reads named here throw a RuntimeException */
    public array $failReads = [];

    /** @var list<string> writes named here throw LegacyUnavailable */
    public array $unavailableWrites = [];

    // ── accounts ──────────────────────────────────────────────────────────────

    /** @var array<string, array{password: string, result: array<string, mixed>}> */
    public array $staffAccounts = [];

    /** @var array<string, array{password: string, row: array<string, mixed>}> */
    public array $parentAccounts = [];

    /** @var array<string, array<string, mixed>> keyed by family id */
    public array $families = [];

    /** @var array<string, array{name: ?string, school_id: ?string}> keyed by "role|sub" */
    public array $identities = [];

    public int $clearedRows = 1;
    public int $registeredRows = 1;

    public function authenticateAny(string $identifier, string $password): ?array
    {
        $this->read('authenticateAny');
        $entry = $this->staffAccounts[$identifier] ?? null;

        return ($entry !== null && $entry['password'] === $password) ? $entry['result'] : null;
    }

    public function authenticateParent(string $identifier, string $password): ?array
    {
        $this->read('authenticateParent');
        $entry = $this->parentAccounts[$identifier] ?? null;

        return ($entry !== null && $entry['password'] === $password) ? $entry['row'] : null;
    }

    public function familyAccount(string $familyId): ?array
    {
        $this->read('familyAccount');

        return $this->families[$familyId] ?? null;
    }

    public function principalIdentity(string $role, string $sub): ?array
    {
        $this->read('principalIdentity');

        return $this->identities[$role . '|' . $sub] ?? null;
    }

    public function clearDeviceToken(string $familyId): int
    {
        $this->write('clearDeviceToken', ['familyId' => $familyId]);

        return $this->clearedRows;
    }

    public function registerDeviceToken(string $familyId, string $token, string $platform): int
    {
        $this->write('registerDeviceToken', ['familyId' => $familyId, 'token' => $token, 'platform' => $platform]);

        return $this->registeredRows;
    }

    // ── family notifications ─────────────────────────────────────────────────

    /** @var array{total: int, rows: list<array<string, mixed>>} */
    public array $familyNotifications = ['total' => 0, 'rows' => []];

    public function page(string $familyId, int $page, int $pageSize): array
    {
        $this->read('page');
        $this->calls[] = ['page', ['familyId' => $familyId, 'page' => $page, 'pageSize' => $pageSize]];

        return $this->familyNotifications;
    }

    public function markSeen(string $familyId, array $ids): int
    {
        $this->write('markSeen', ['familyId' => $familyId, 'ids' => $ids]);

        return count($ids);
    }

    // ── family records ───────────────────────────────────────────────────────

    /** @var array<string, list<array<string, mixed>>> keyed by family id */
    public array $childRows = [];

    /** @var array<string, array<string, mixed>> keyed by student id */
    public array $studentRows = [];

    /** @var array<string, array<string, mixed>> keyed by family id */
    public array $familyRows = [];

    /** @var array{label: string, arrival: ?string, expectedArrival: ?string, expectedDeparture: ?string, color: string} */
    public array $todayFragment = [
        'label' => 'Absent', 'arrival' => null, 'expectedArrival' => null, 'expectedDeparture' => null, 'color' => '#dc2626',
    ];

    /** @var array{presences: int, absences: int, retards: int} */
    public array $countsFragment = ['presences' => 0, 'absences' => 0, 'retards' => 0];

    /** @var array<string, mixed> */
    public array $weeklyFragment = [
        'points' => [], 'presentCount' => 0, 'absentCount' => 0, 'retardCount' => 0, 'rate' => 0,
    ];

    /** @var array{classBlocks: list<array<string, mixed>>, overallAverage: int} */
    public array $scoresFragment = ['classBlocks' => [], 'overallAverage' => 0];

    /** @var list<array<string, mixed>> */
    public array $feedRows = [];

    /** @var array<string, mixed>|null */
    public ?array $delayRow = null;

    /** @var list<array<string, mixed>> */
    public array $delayRows = [];

    /** @var array{inserted: int, skipped: list<string>}|null */
    public ?array $delayRequestResult = null;

    /** @var list<array<string, mixed>> */
    public array $receiptRows = [];

    /** @var array<string, mixed> */
    public array $monthTrackerFragment = [
        'feeType' => 'Minerval', 'schoolYear' => '2026', 'yearLabel' => '2026 / 2027', 'months' => [],
    ];

    /** @var list<array<string, mixed>> */
    public array $bulletinRows = [];

    public function childrenOf(string $familyId): array
    {
        $this->read('childrenOf');

        return $this->childRows[$familyId] ?? [];
    }

    public function studentRow(string $studentId): ?array
    {
        $this->read('studentRow');

        return $this->studentRows[$studentId] ?? null;
    }

    public function familyRow(string $familyId, string $schoolId): ?array
    {
        $this->read('familyRow');

        return $this->familyRows[$familyId] ?? null;
    }

    public function today(string $studentId, string $schoolId, string $class): array
    {
        $this->read('today');

        return $this->todayFragment;
    }

    public function attendanceCounts(string $studentId, string $schoolId, string $class): array
    {
        $this->read('attendanceCounts');

        return $this->countsFragment;
    }

    public function weekly(string $studentId, string $schoolId): array
    {
        $this->read('weekly');

        return $this->weeklyFragment;
    }

    public function classScores(string $studentId, string $class, string $schoolId): array
    {
        $this->read('classScores');

        return $this->scoresFragment;
    }

    public function feed(string $studentId): array
    {
        $this->read('feed');

        return $this->feedRows;
    }

    public function delay(string $studentId): ?array
    {
        $this->read('delay');

        return $this->delayRow;
    }

    public function delaysOf(string $familyId): array
    {
        $this->read('delaysOf');

        return $this->delayRows;
    }

    public function requestDelay(string $familyId, array $studentIds, float $amount, string $expiry, string $reason): ?array
    {
        $this->write('requestDelay', [
            'familyId' => $familyId, 'studentIds' => $studentIds, 'amount' => $amount, 'expiry' => $expiry, 'reason' => $reason,
        ]);

        return $this->delayRequestResult;
    }

    public function receipts(string $studentId): array
    {
        $this->read('receipts');

        return $this->receiptRows;
    }

    public function monthTracker(string $studentId, string $schoolId): array
    {
        $this->read('monthTracker');

        return $this->monthTrackerFragment;
    }

    public function bulletins(string $studentId): array
    {
        $this->read('bulletins');

        return $this->bulletinRows;
    }

    // ── school records ───────────────────────────────────────────────────────

    /** @var array<string, array<string, mixed>> */
    public array $schools = [];

    /** @var list<string> files that exist under the assets root */
    public array $assets = [];

    /** @var array{USD: float, CDF: float, UGX: float} */
    public array $rateTable = ['USD' => 1.0, 'CDF' => 2800.0, 'UGX' => 3700.0];

    /** @var array{student_scores: string, mobile_payment: string} */
    public array $privacyTable = ['student_scores' => 'active', 'mobile_payment' => 'active'];

    /** @var list<array<string, mixed>> */
    public array $classes = [];

    /** @var array{total: int, days: array<string, array{present: int, late: int}>} */
    public array $presence = ['total' => 0, 'days' => []];

    /** @var array{students: int, teachers: int, staff: int, parents: int, documents: int, classes: int, pendingExpenses: int} */
    public array $dashboard = [
        'students' => 0, 'teachers' => 0, 'staff' => 0, 'parents' => 0, 'documents' => 0, 'classes' => 0, 'pendingExpenses' => 0,
    ];

    /** @var array<string, mixed>|null */
    public ?array $rate = null;

    public function schoolRow(string $schoolId): ?array
    {
        $this->read('schoolRow');

        return $this->schools[$schoolId] ?? null;
    }

    public function assetExists(string $relativeFromAssets): bool
    {
        return in_array($relativeFromAssets, $this->assets, true);
    }

    public function rates(string $schoolId): array
    {
        return $this->rateTable;
    }

    public function privacy(string $schoolId): array
    {
        $this->read('privacy');

        return $this->privacyTable;
    }

    public function classesWithTimes(string $schoolId): array
    {
        $this->read('classesWithTimes');

        return $this->classes;
    }

    public function presenceCounts(string $schoolId, string $from, string $to): array
    {
        $this->read('presenceCounts');

        return $this->presence;
    }

    public function dashboardCounts(string $schoolId): array
    {
        $this->read('dashboardCounts');

        return $this->dashboard;
    }

    public function exchangeRate(string $schoolId): ?array
    {
        return $this->rate;
    }

    // ── admin ────────────────────────────────────────────────────────────────

    /** @var array{total: int, unseen: int, rows: list<array<string, mixed>>} */
    public array $adminNotifications = ['total' => 0, 'unseen' => 0, 'rows' => []];

    public int $unseen = 0;

    /** @var array<string, string> keyed by device token */
    public array $devicePrefsByToken = [];

    /** @var list<array<string, mixed>> */
    public array $events = [];

    public bool $eventExists = true;
    public int $nextEventId = 42;

    public function notifications(string $schoolId, int $page, int $pageSize, ?string $category): array
    {
        $this->read('notifications');
        $this->calls[] = ['notifications', ['schoolId' => $schoolId, 'page' => $page, 'pageSize' => $pageSize, 'category' => $category]];

        return $this->adminNotifications;
    }

    public function notifyAdmin(string $schoolId, string $category, string $title, string $body, array $data): void
    {
        $this->write('notifyAdmin', ['schoolId' => $schoolId, 'category' => $category, 'title' => $title, 'body' => $body, 'data' => $data]);
    }

    public function unseenCount(string $schoolId): int
    {
        return $this->unseen;
    }

    public function markNotificationsSeen(string $schoolId, ?array $ids): int
    {
        $this->write('markNotificationsSeen', ['schoolId' => $schoolId, 'ids' => $ids]);

        return $ids === null ? 0 : count($ids);
    }

    public function registerDevice(string $schoolId, string $token, string $platform): void
    {
        $this->write('registerDevice', ['schoolId' => $schoolId, 'token' => $token, 'platform' => $platform]);
    }

    public function unregisterDevice(string $schoolId, string $token): void
    {
        $this->write('unregisterDevice', ['schoolId' => $schoolId, 'token' => $token]);
    }

    public function devicePrefs(string $schoolId, string $token): ?string
    {
        $this->read('devicePrefs');

        return $this->devicePrefsByToken[$token] ?? null;
    }

    public function saveDevicePrefs(string $schoolId, string $token, string $platform, string $prefsJson): void
    {
        $this->write('saveDevicePrefs', ['schoolId' => $schoolId, 'token' => $token, 'platform' => $platform, 'prefs' => $prefsJson]);
    }

    public function eventsBetween(string $schoolId, string $from, string $to): array
    {
        $this->read('eventsBetween');
        $this->calls[] = ['eventsBetween', ['from' => $from, 'to' => $to]];

        return $this->events;
    }

    public function upcomingEvents(string $schoolId, string $fromDay, int $limit): array
    {
        $this->read('upcomingEvents');
        $this->calls[] = ['upcomingEvents', ['fromDay' => $fromDay, 'limit' => $limit]];

        return $this->events;
    }

    public function createEvent(string $schoolId, array $fields): int
    {
        $this->write('createEvent', ['schoolId' => $schoolId, 'fields' => $fields]);

        return $this->nextEventId;
    }

    public function updateEvent(string $schoolId, int $id, array $fields): bool
    {
        $this->write('updateEvent', ['schoolId' => $schoolId, 'id' => $id, 'fields' => $fields]);

        return $this->eventExists;
    }

    public function deleteEvent(string $schoolId, int $id): bool
    {
        $this->write('deleteEvent', ['schoolId' => $schoolId, 'id' => $id]);

        return $this->eventExists;
    }

    // ── device ───────────────────────────────────────────────────────────────

    /** @var array<string, mixed> */
    public array $arrivalRow = ['arrival_time' => null, 'departure_time' => null, 'last_modified' => null];

    /** @var list<array<string, mixed>> */
    public array $scanLogs = [];

    /** @var list<array<string, mixed>> */
    public array $enrolled = [];

    /** @var list<array<string, mixed>> */
    public array $roster = [];

    /** @var list<string> */
    public array $classNamesList = [];

    public function saveArrivalTimes(string $schoolId, string $type, string $referenceId, ?string $arrival, ?string $departure): array
    {
        $this->write('saveArrivalTimes', [
            'schoolId' => $schoolId, 'type' => $type, 'referenceId' => $referenceId, 'arrival' => $arrival, 'departure' => $departure,
        ]);

        return $this->arrivalRow;
    }

    public function saveFingerprint(string $userId, string $template): void
    {
        $this->write('saveFingerprint', ['userId' => $userId, 'template' => $template]);
    }

    public function saveEnrolment(string $userId, string $schoolId, string $classroom, string $leftThumb, string $rightThumb): void
    {
        $this->write('saveEnrolment', [
            'userId' => $userId, 'schoolId' => $schoolId, 'classroom' => $classroom, 'left' => $leftThumb, 'right' => $rightThumb,
        ]);
    }

    public function markSynced(string $schoolId, string $machineIp, array $userIds): int
    {
        $this->write('markSynced', ['schoolId' => $schoolId, 'ip' => $machineIp, 'userIds' => $userIds]);

        return count($userIds);
    }

    public function scanLogsSince(string $since, string $day): array
    {
        $this->read('scanLogsSince');
        $this->calls[] = ['scanLogsSince', ['since' => $since, 'day' => $day]];

        return $this->scanLogs;
    }

    public function enrolledStudents(string $schoolId, string $class): array
    {
        $this->read('enrolledStudents');
        $this->calls[] = ['enrolledStudents', ['schoolId' => $schoolId, 'class' => $class]];

        return $this->enrolled;
    }

    public function staffRoster(string $schoolId): array
    {
        $this->read('staffRoster');

        return $this->roster;
    }

    public function classNames(string $schoolId): array
    {
        $this->read('classNames');

        return $this->classNamesList;
    }

    // ── stock ────────────────────────────────────────────────────────────────

    /** @var array<string, mixed>|null */
    public ?array $pending = null;

    /** @var array<string, array{mode: string, threshold: int, status: string}> keyed by signature id */
    public array $signatureRequests = [];

    /** @var array<string, array{student_uniqid: string, full_name: string, class: string}> */
    public array $activeStudents = [];

    public int $verdictRows = 1;

    public function nextPending(string $schoolId): ?array
    {
        $this->read('nextPending');

        return $this->pending;
    }

    public function signatureRequest(string $schoolId, string $signatureId): ?array
    {
        $this->read('signatureRequest');

        return $this->signatureRequests[$signatureId] ?? null;
    }

    public function activeStudent(string $schoolId, string $studentId): ?array
    {
        $this->read('activeStudent');

        return $this->activeStudents[$studentId] ?? null;
    }

    public function recordVerdict(string $schoolId, string $signatureId, array $verdict): int
    {
        $this->write('recordVerdict', ['schoolId' => $schoolId, 'signatureId' => $signatureId, 'verdict' => $verdict]);

        return $this->verdictRows;
    }

    // ── bus ──────────────────────────────────────────────────────────────────

    /** @var array<string, array<string, mixed>> keyed by student id */
    public array $passengers = [];

    /** @var list<array<string, mixed>> */
    public array $busEvents = [];

    public function passengerOf(string $schoolId, string $studentId): ?array
    {
        $this->read('passengerOf');

        return $this->passengers[$studentId] ?? null;
    }

    public function eventsToday(string $schoolId, string $uid): array
    {
        $this->read('eventsToday');

        return $this->busEvents;
    }

    // ── tenant gate ──────────────────────────────────────────────────────────

    /** @var array<string, array<string, mixed>> keyed by the token's sub */
    public array $gateRows = [];

    public function schoolRowFor(string $role, string $sub): ?array
    {
        $this->read('schoolRowFor');

        return $this->gateRows[$sub] ?? null;
    }

    // ── scan intake ──────────────────────────────────────────────────────────

    /** @var array{accepted: bool, message: string, linked_recorded: int} */
    public array $scanReceipt = ['accepted' => true, 'message' => 'Premier scan (Matin) enregistré avec succès.', 'linked_recorded' => 0];

    public ?string $scanRefusal = null;

    public function record(string $personId, string $timestamp, string $machineIp): array
    {
        $this->write('record', ['personId' => $personId, 'timestamp' => $timestamp, 'machineIp' => $machineIp]);

        if ($this->scanRefusal !== null) {
            throw new LegacyRefusal($this->scanRefusal);
        }

        return $this->scanReceipt;
    }

    // ── plumbing ─────────────────────────────────────────────────────────────

    /** @return list<array{0: string, 1: array<int|string, mixed>}> the writes, in order */
    public function writes(): array
    {
        return array_values(array_filter($this->calls, static fn (array $c): bool => !in_array($c[0], self::READ_OPS, true)));
    }

    /** Reads that the fake records for an assertion; every other read is silent. */
    private const READ_OPS = ['page', 'notifications', 'eventsBetween', 'upcomingEvents', 'scanLogsSince', 'enrolledStudents'];

    private function read(string $op): void
    {
        if (in_array($op, $this->failReads, true)) {
            throw new \RuntimeException("fake read failure: {$op}");
        }
    }

    /** @param array<string, mixed> $args */
    private function write(string $op, array $args): void
    {
        $this->calls[] = [$op, $args];

        if (in_array($op, $this->unavailableWrites, true)) {
            throw LegacyUnavailable::for(self::class, $op);
        }
    }
}
