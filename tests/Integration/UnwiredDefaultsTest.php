<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolApiV1\Application\Support\LegacyUnavailable;
use Plugins\SchoolApiV1\Infrastructure\Defaults\UnwiredAdminRecords;
use Plugins\SchoolApiV1\Infrastructure\Defaults\UnwiredBusRecords;
use Plugins\SchoolApiV1\Infrastructure\Defaults\UnwiredDeviceRecords;
use Plugins\SchoolApiV1\Infrastructure\Defaults\UnwiredFamilyNotifications;
use Plugins\SchoolApiV1\Infrastructure\Defaults\UnwiredFamilyRecords;
use Plugins\SchoolApiV1\Infrastructure\Defaults\UnwiredLegacyAccounts;
use Plugins\SchoolApiV1\Infrastructure\Defaults\UnwiredScanIntake;
use Plugins\SchoolApiV1\Infrastructure\Defaults\UnwiredSchoolRecords;
use Plugins\SchoolApiV1\Infrastructure\Defaults\UnwiredSchoolStatusGate;
use Plugins\SchoolApiV1\Infrastructure\Defaults\UnwiredStockSignatures;

/**
 * Every Unwired default answers what the LEGACY answers over an empty database
 * (reads), or refuses to pretend a write happened (writes). These are the answers
 * a deployment gives before its adapters are written, so they are pinned here.
 */
final class UnwiredDefaultsTest extends TestCase
{
    /** @return list<array{0: callable}> every write, each of which must throw */
    public static function writes(): iterable
    {
        yield 'clearDeviceToken' => [static fn () => (new UnwiredLegacyAccounts())->clearDeviceToken('F')];
        yield 'registerDeviceToken' => [static fn () => (new UnwiredLegacyAccounts())->registerDeviceToken('F', 'T', 'ios')];
        yield 'markSeen' => [static fn () => (new UnwiredFamilyNotifications())->markSeen('F', [1])];
        yield 'requestDelay' => [static fn () => (new UnwiredFamilyRecords())->requestDelay('F', ['S'], 1.0, '2999-01-01', 'r')];
        yield 'markNotificationsSeen' => [static fn () => (new UnwiredAdminRecords())->markNotificationsSeen('S', null)];
        yield 'registerDevice' => [static fn () => (new UnwiredAdminRecords())->registerDevice('S', 'T', 'ios')];
        yield 'unregisterDevice' => [static fn () => (new UnwiredAdminRecords())->unregisterDevice('S', 'T')];
        yield 'saveDevicePrefs' => [static fn () => (new UnwiredAdminRecords())->saveDevicePrefs('S', 'T', 'ios', '{}')];
        yield 'createEvent' => [static fn () => (new UnwiredAdminRecords())->createEvent('S', [])];
        yield 'updateEvent' => [static fn () => (new UnwiredAdminRecords())->updateEvent('S', 1, [])];
        yield 'deleteEvent' => [static fn () => (new UnwiredAdminRecords())->deleteEvent('S', 1)];
        yield 'notifyAdmin' => [static fn () => (new UnwiredAdminRecords())->notifyAdmin('S', 'messages', 't', 'b', [])];
        yield 'saveArrivalTimes' => [static fn () => (new UnwiredDeviceRecords())->saveArrivalTimes('S', 'class', '6A', '07:30', null)];
        yield 'saveFingerprint' => [static fn () => (new UnwiredDeviceRecords())->saveFingerprint('U', 'TPL')];
        yield 'saveEnrolment' => [static fn () => (new UnwiredDeviceRecords())->saveEnrolment('U', 'S', '6A', 'L', 'R')];
        yield 'markSynced' => [static fn () => (new UnwiredDeviceRecords())->markSynced('S', 'ip', ['U'])];
        yield 'recordVerdict' => [static fn () => (new UnwiredStockSignatures())->recordVerdict('S', 'SIG', [])];
        yield 'scan record' => [static fn () => (new UnwiredScanIntake())->record('U', '2026-11-12 07:15:30', 'ip')];
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('writes')]
    public function a_write_with_no_adapter_throws_and_never_pretends(callable $write): void
    {
        $this->expectException(LegacyUnavailable::class);
        $write();
    }

    #[Test]
    public function the_account_reads_fail_closed_for_sign_in_and_answer_no_family(): void
    {
        $accounts = new UnwiredLegacyAccounts();

        $this->assertNull($accounts->authenticateAny('a@b.test', 'x'));
        $this->assertNull($accounts->authenticateParent('a@b.test', 'x'));
        $this->assertNull($accounts->familyAccount('F'));
        $this->assertNull($accounts->principalIdentity('teacher', 'T'));
    }

    #[Test]
    public function an_empty_family_has_an_empty_alert_history(): void
    {
        $this->assertSame(['total' => 0, 'rows' => []], (new UnwiredFamilyNotifications())->page('F', 1, 20));
    }

    #[Test]
    public function a_child_with_no_data_is_absent_today_with_zero_counts(): void
    {
        $records = new UnwiredFamilyRecords();

        $this->assertSame(
            ['label' => 'Absent', 'arrival' => null, 'expectedArrival' => null, 'expectedDeparture' => null, 'color' => '#dc2626'],
            $records->today('ST', 'S', '6A'),
        );
        $this->assertSame(['presences' => 0, 'absences' => 0, 'retards' => 0], $records->attendanceCounts('ST', 'S', '6A'));
        $this->assertSame(['classBlocks' => [], 'overallAverage' => 0], $records->classScores('ST', '6A', 'S'));
        $this->assertSame([], $records->feed('ST'));
        $this->assertNull($records->delay('ST'));
        $this->assertSame([], $records->receipts('ST'));
        $this->assertSame([], $records->bulletins('ST'));
    }

    #[Test]
    public function the_week_is_seven_absent_days_labelled_as_the_legacy_labels_them(): void
    {
        $week = (new UnwiredFamilyRecords())->weekly('ST', 'S');

        $this->assertCount(7, $week['points']);
        $this->assertSame(7, $week['absentCount']);
        $this->assertSame(0, $week['presentCount']);
        $this->assertSame(0, $week['retardCount']);
        $this->assertSame(0, $week['rate']);
        foreach ($week['points'] as $p) {
            $this->assertContains($p['label'], ['L', 'M', 'J', 'V', 'S', 'D'], 'French single-letter weekday');
            $this->assertFalse($p['present']);
            $this->assertFalse($p['late']);
        }
        $this->assertSame((new \DateTimeImmutable())->format('Y-m-d'), $week['points'][6]['date'], 'the last day is today');
    }

    #[Test]
    public function the_month_tracker_has_ten_unpaid_months_in_the_school_order(): void
    {
        $tracker = (new UnwiredFamilyRecords())->monthTracker('ST', 'S');

        $this->assertSame('Minerval', $tracker['feeType']);
        $this->assertSame([8, 9, 10, 11, 0, 1, 2, 3, 4, 5], array_column($tracker['months'], 'month'));
        $this->assertSame(['unpaid'], array_values(array_unique(array_column($tracker['months'], 'status'))));
        $this->assertNull($tracker['months'][0]['remainingUsd']);
    }

    #[Test]
    public function a_school_with_no_settings_has_the_legacy_rates_and_active_switches(): void
    {
        $school = new UnwiredSchoolRecords();

        $this->assertSame(['USD' => 1.0, 'CDF' => 2800.0, 'UGX' => 3700.0], $school->rates('S'));
        $this->assertSame(['student_scores' => 'active', 'mobile_payment' => 'active'], $school->privacy('S'));
        $this->assertNull($school->exchangeRate('S'));
        $this->assertNull($school->schoolRow('S'));
        $this->assertFalse($school->assetExists('uploads/profile/Mini/a.png'));
        $this->assertSame([], $school->classesWithTimes('S'));
    }

    #[Test]
    public function the_dashboard_counts_are_zero_as_the_legacy_zeroes_an_absent_module(): void
    {
        $this->assertSame(
            ['students' => 0, 'teachers' => 0, 'staff' => 0, 'parents' => 0, 'documents' => 0, 'classes' => 0, 'pendingExpenses' => 0],
            (new UnwiredSchoolRecords())->dashboardCounts('S'),
        );
    }

    #[Test]
    public function the_admin_reads_are_empty_and_the_gateway_reads_are_empty(): void
    {
        $admin = new UnwiredAdminRecords();
        $device = new UnwiredDeviceRecords();

        $this->assertSame(['total' => 0, 'unseen' => 0, 'rows' => []], $admin->notifications('S', 1, 10, null));
        $this->assertSame([], $admin->eventsBetween('S', '2026-11-01', '2026-11-30'));
        $this->assertNull($admin->devicePrefs('S', 'T'));
        $this->assertSame([], $device->scanLogsSince('1970-01-01 00:00:00', '2026-11-12'));
        $this->assertSame([], $device->enrolledStudents('S', '6A'));
        $this->assertSame([], $device->staffRoster('S'));
        $this->assertSame([], $device->classNames('S'));
    }

    #[Test]
    public function an_unwired_stock_poll_says_nothing_is_pending_and_an_unknown_request_is_none(): void
    {
        $stock = new UnwiredStockSignatures();

        $this->assertNull($stock->nextPending('S'));
        $this->assertNull($stock->signatureRequest('S', 'SIG'));
        $this->assertNull($stock->activeStudent('S', 'ST'));
    }

    #[Test]
    public function an_unwired_bus_says_not_enrolled_which_is_misleading_and_documented(): void
    {
        // PORT.md §5: a child who IS on the bus is reported NOT_ENROLLED here.
        $this->assertNull((new UnwiredBusRecords())->passengerOf('S', 'ST'));
        $this->assertSame([], (new UnwiredBusRecords())->eventsToday('S', 'U'));
    }

    #[Test]
    public function an_unwired_gate_resolves_no_school_so_nothing_is_enforced(): void
    {
        $this->assertNull((new UnwiredSchoolStatusGate())->schoolRowFor('admin', 'S'));
    }
}
