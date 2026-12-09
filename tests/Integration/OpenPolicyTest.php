<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Plugins\SchoolApiV1\Infrastructure\Http\Controllers\DeviceController;
use Plugins\SchoolApiV1\Tests\Support\ApiTestCase;
use Plugins\SchoolApiV1\Tests\Support\FakeLegacy;
use Plugins\SchoolApiV1\Tests\Support\ModuleHarness;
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

/**
 * THE SWITCH, LEVEL BY LEVEL. `SCHOOL_API_V1_OPEN_ENDPOINTS` decides which open
 * endpoints need a bearer token. The default must be the legacy's own posture.
 */
final class OpenPolicyTest extends ApiTestCase
{
    private function harness(string $open, FakeLegacy $fake): ModuleHarness
    {
        $ports = [];
        foreach ([LegacyAccounts::class, FamilyNotifications::class, FamilyRecords::class, SchoolRecords::class,
            AdminRecords::class, DeviceRecords::class, StockSignatures::class, BusRecords::class,
            SchoolStatusGate::class, ScanIntake::class] as $port) {
            $ports[$port] = $fake;
        }

        return new ModuleHarness($ports, open: $open);
    }

    #[Test]
    public function the_default_is_the_legacy_posture_every_open_endpoint_is_anonymous(): void
    {
        $fake = new FakeLegacy();
        $h = new ModuleHarness([ScanIntake::class => $fake, DeviceRecords::class => $fake]);

        // The read the switch still governs under the default: the class list (api/api.php:15-25),
        // which carries no personal or template data. The staff roster is no longer governed (PORT.md 3.2).
        $r = $h->call(DeviceController::class, 'dispatch', ModuleHarness::request('GET', '/api/api.php', ['action' => 'get_classes', 'school_id' => 'SCH-1']));

        $this->assertSame(200, $r->getStatusCode());
    }

    /**
     * The level, whether a DATA READ needs a token, and whether a device WRITE does.
     *
     * @return iterable<string, array{0: string, 1: bool, 2: bool}>
     */
    public static function levels(): iterable
    {
        yield 'allow'                          => ['allow', false, false];
        // `reads` closes nothing now: every endpoint that answered personal, roster or
        // template data is a bearer read regardless of the switch (PORT.md 3.2).
        yield 'reads'                          => ['reads', false, false];
        yield 'all'                            => ['all', true, true];
        yield 'a typo closes the endpoint too' => ['alow', true, true];
    }

    #[Test]
    #[DataProvider('levels')]
    public function a_data_read_without_a_token(string $level, bool $needsToken, bool $writeNeedsToken): void
    {
        $h = $this->harness($level, new FakeLegacy());

        $r = $h->call(DeviceController::class, 'dispatch', ModuleHarness::request('GET', '/api/api.php', ['action' => 'get_classes', 'school_id' => 'SCH-1']));

        if ($needsToken) {
            $this->assertResponse(401, [
                'error' => 'Jeton d’autorisation manquant.', 'message' => 'Jeton d’autorisation manquant.', 'code' => 'missing_token',
            ], $r);
        } else {
            $this->assertSame(200, $r->getStatusCode());
        }
    }

    /**
     * stock_signature_pending and the day log are bearer reads at EVERY level, the
     * default included. The switch can only tighten the endpoints it governs; it
     * cannot open these two (PORT.md section 3.2).
     */
    #[Test]
    #[DataProvider('levels')]
    public function every_template_read_needs_a_token_at_every_level(string $level, bool $needsToken, bool $writeNeedsToken): void
    {
        $h = $this->harness($level, new FakeLegacy());

        $log = $h->call(DeviceController::class, 'scanLog', ModuleHarness::request('GET', '/api/get_students.php', ['school_id' => 'SCH-1']));
        $this->assertSame(401, $log->getStatusCode(), "day log at {$level}");

        $poll = $h->call(DeviceController::class, 'stockPending', ModuleHarness::request('GET', '/api/stock_signature_pending.php', ['school_id' => 'SCH-1']));
        $this->assertSame(401, $poll->getStatusCode(), "template poll at {$level}");

        // api/api.php's two template reads: the enrolled students and the staff roster.
        $students = $h->call(DeviceController::class, 'dispatch', ModuleHarness::request('GET', '/api/api.php', ['action' => 'get_students', 'school_id' => 'SCH-1']));
        $this->assertSame(401, $students->getStatusCode(), "api.php students at {$level}");

        $staff = $h->call(DeviceController::class, 'dispatch', ModuleHarness::request('GET', '/api/api.php', ['action' => 'get_teachers_staff', 'school_id' => 'SCH-1']));
        $this->assertSame(401, $staff->getStatusCode(), "api.php staff at {$level}");
    }

    #[Test]
    #[DataProvider('levels')]
    public function a_device_write_without_a_token(string $level, bool $needsToken, bool $writeNeedsToken): void
    {
        // A write is NOT a data read: `reads` leaves it open, `all` and a typo close it.
        $h = $this->harness($level, new FakeLegacy());

        $r = $h->call(DeviceController::class, 'saveAttendance', ModuleHarness::form('POST', '/api/save_attendance.php', [
            'user_id' => 'ST-1', 'school_id' => 'SCH-1', 'machine_ip' => '10.0.0.1', 'timestamp' => '2026-11-12 07:15:30',
        ]));

        if ($writeNeedsToken) {
            // The device's own answer shape is lost here, which PORT.md §3 records.
            $this->assertResponse(401, [
                'error' => 'Jeton d’autorisation manquant.', 'message' => 'Jeton d’autorisation manquant.', 'code' => 'missing_token',
            ], $r);
        } else {
            $this->assertSame(200, $r->getStatusCode());
        }
    }

    #[Test]
    public function with_the_switch_closed_a_token_opens_the_endpoint(): void
    {
        $h = $this->harness('all', new FakeLegacy());
        $r = $h->call(DeviceController::class, 'scanLog', ModuleHarness::request(
            'GET', '/api/get_students.php', ['school_id' => 'SCH-1'], [], '', ModuleHarness::bearerHeader($this->token('SCH-1', 'admin')),
        ));

        $this->assertResponse(200, ['status' => 'success', 'data' => []], $r);
    }
}
