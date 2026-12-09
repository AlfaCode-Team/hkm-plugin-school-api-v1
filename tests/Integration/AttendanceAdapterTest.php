<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolApiV1\Application\Support\LegacyRefusal;
use Plugins\SchoolApiV1\Infrastructure\Adapters\AttendanceScanIntake;
use Plugins\SchoolAttendance\API\Contracts\SchoolAttendanceContract;
use Plugins\SchoolAttendance\API\DTO\RecordScanCommand;
use Plugins\SchoolAttendance\API\DTO\ScanReceipt;
use Plugins\SchoolAttendance\API\Exceptions\AttendanceRefused;

/**
 * The one real sibling answer: `school.attendance` records the scan. Its contract
 * is the stub here, so this proves the MAPPING and the refusal translation, not
 * the sibling's own rules (which it does not test, and nor do we).
 */
final class AttendanceAdapterTest extends TestCase
{
    #[Test]
    public function the_receipt_maps_onto_the_three_facts_the_legacy_returned(): void
    {
        $seen = null;
        $sibling = $this->createStub(SchoolAttendanceContract::class);
        $sibling->method('recordScan')->willReturnCallback(static function (RecordScanCommand $c) use (&$seen): ScanReceipt {
            $seen = $c;

            return new ScanReceipt(
                accepted: true,
                outcome: 'recorded',
                message: 'Premier scan (Matin) enregistré avec succès.',
                scansBefore: 0,
                familyNotification: 'arrival',
                scheduleOrigin: 'class',
                scheduleWasConfigured: true,
                linkedRecorded: 2,
            );
        });

        $result = (new AttendanceScanIntake($sibling))->record('ST-1', '2026-11-12 07:15:30', '10.0.0.1');

        $this->assertSame(['accepted' => true, 'message' => 'Premier scan (Matin) enregistré avec succès.', 'linked_recorded' => 2], $result);
        $this->assertSame('ST-1', $seen->personId);
        $this->assertSame('2026-11-12 07:15:30', $seen->timestamp);
        $this->assertSame('10.0.0.1', $seen->machineIp);
        $this->assertTrue($seen->alsoRecordLinkedAccounts, 'linked accounts are recorded, as the legacy does');
    }

    #[Test]
    public function a_refusal_is_not_a_sibling_exception_on_the_way_out(): void
    {
        $sibling = $this->createStub(SchoolAttendanceContract::class);
        $sibling->method('recordScan')->willThrowException(AttendanceRefused::invalid('Machine inconnue.'));

        try {
            (new AttendanceScanIntake($sibling))->record('ST-1', '2026-11-12 07:15:30', 'x');
            $this->fail('a refusal must be thrown');
        } catch (LegacyRefusal $e) {
            $this->assertSame('Machine inconnue.', $e->getMessage());
            $this->assertInstanceOf(AttendanceRefused::class, $e->getPrevious(), 'the cause is kept for the log, not the wire');
        }
    }

    #[Test]
    public function a_refused_receipt_is_still_an_answer_not_an_error(): void
    {
        $sibling = $this->createStub(SchoolAttendanceContract::class);
        $sibling->method('recordScan')->willReturn(new ScanReceipt(
            accepted: false, outcome: 'duplicate', message: 'Scan ignoré.', scansBefore: 2,
            familyNotification: null, scheduleOrigin: 'class', scheduleWasConfigured: true, linkedRecorded: 0,
        ));

        $result = (new AttendanceScanIntake($sibling))->record('ST-1', '2026-11-12 07:15:30', '10.0.0.1');

        $this->assertFalse($result['accepted']);
        $this->assertSame(0, $result['linked_recorded']);
    }
}
