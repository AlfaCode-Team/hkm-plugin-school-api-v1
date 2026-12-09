<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1;

use AlfacodeTeam\PhpServicePlatform\Kernel\Container\ModuleContainer;
use AlfacodeTeam\PhpServicePlatform\Kernel\Contracts\ModuleContract;
use AlfacodeTeam\PhpServicePlatform\Kernel\Events\EventBus;
use AlfacodeTeam\PhpServicePlatform\Kernel\Pipelines\Cli\CliPipeline;
use AlfacodeTeam\PhpServicePlatform\Kernel\Pipelines\Http\HttpPipeline;
use AlfacodeTeam\PhpServicePlatform\Kernel\Pipelines\Worker\WorkerPipeline;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\ClockPort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\SystemClock;
use Plugins\SchoolApiV1\API\Contracts\SchoolApiV1Contract;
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
use Plugins\SchoolApiV1\Application\Services\AdminService;
use Plugins\SchoolApiV1\Application\Services\AuthService;
use Plugins\SchoolApiV1\Application\Services\CatalogueService;
use Plugins\SchoolApiV1\Application\Services\DeviceService;
use Plugins\SchoolApiV1\Application\Services\LegacyGuard;
use Plugins\SchoolApiV1\Application\Services\ParentService;
use Plugins\SchoolApiV1\Application\Services\SessionEndpoints;
use Plugins\SchoolApiV1\Application\Services\StudentService;
use Plugins\SchoolApiV1\Infrastructure\Adapters\AttendanceScanIntake;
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
use Plugins\SchoolAttendance\API\Contracts\SchoolAttendanceContract;

/**
 * SchoolApiV1 — wires the `school.api_v1` domain.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * TWO SETTINGS, BOTH DECLARED IN module.json config[]
 * ════════════════════════════════════════════════════════════════════════════
 *
 *   SCHOOL_API_V1_JWT_SECRET      the HS256 secret the legacy signed tokens with.
 *                                 REQUIRED, with no fallback. The legacy falls
 *                                 back to a committed literal when its variable
 *                                 is unset (PORT.md §3); this port does not.
 *   SCHOOL_API_V1_OPEN_ENDPOINTS  allow | reads | all. Default `allow`, the
 *                                 legacy's own posture. PORT.md §3 says what each
 *                                 level breaks. An unknown value closes the
 *                                 endpoints (LegacyGuard::openEndpoint).
 *
 * ════════════════════════════════════════════════════════════════════════════
 * EVERY PORT: THE SIBLING IF ONE ANSWERS, A FAIL-SAFE DEFAULT IF NONE DOES
 * ════════════════════════════════════════════════════════════════════════════
 *
 * Each narrow port is bound to its Unwired* default unless the project has bound
 * an adapter first (`has()`), so a deployment that writes an adapter wins without
 * a kernel change. The one sibling answer in this module is `school.attendance`,
 * bound to {@see AttendanceScanIntake} only when its contract resolves.
 *
 * `requires[]` names `school.attendance` because a real adapter depends on it.
 * Every other port has NO sibling this module can name without inventing a
 * dependency, so none is declared (PORT.md §5).
 */
final class Provider implements ModuleContract
{
    public function solves(): string
    {
        return 'school.api_v1';
    }

    /** @return list<string> module DOMAINS — mirrors module.json "requires" */
    public function requires(): array
    {
        return ['school.attendance'];
    }

    /** @return list<class-string> */
    public function exposes(): array
    {
        return [SchoolApiV1Contract::class];
    }

    public function register(ModuleContainer $container): void
    {
        $secret = (string) env('SCHOOL_API_V1_JWT_SECRET', '');
        $open   = (string) env('SCHOOL_API_V1_OPEN_ENDPOINTS', LegacyGuard::OPEN_ALLOW);

        $clock = $container->has(ClockPort::class)
            ? $container->make(ClockPort::class)
            : new SystemClock();

        $now = static fn (): int => $clock->now()->getTimestamp();

        // ── the narrow ports ─────────────────────────────────────────────────
        self::port($container, LegacyAccounts::class,         UnwiredLegacyAccounts::class);
        self::port($container, FamilyNotifications::class,    UnwiredFamilyNotifications::class);
        self::port($container, FamilyRecords::class,          UnwiredFamilyRecords::class);
        self::port($container, SchoolRecords::class,          UnwiredSchoolRecords::class);
        self::port($container, AdminRecords::class,           UnwiredAdminRecords::class);
        self::port($container, DeviceRecords::class,          UnwiredDeviceRecords::class);
        self::port($container, StockSignatures::class,        UnwiredStockSignatures::class);
        self::port($container, BusRecords::class,             UnwiredBusRecords::class);
        self::port($container, SchoolStatusGate::class,       UnwiredSchoolStatusGate::class);

        // The one sibling answer: school.attendance records the scan.
        if ($container->has(SchoolAttendanceContract::class)) {
            $container->bindInternal(
                ScanIntake::class,
                static fn ($c): ScanIntake => new AttendanceScanIntake($c->make(SchoolAttendanceContract::class)),
            );
        } else {
            self::port($container, ScanIntake::class, UnwiredScanIntake::class);
        }

        // ── the guard and the services ───────────────────────────────────────
        $container->bindInternal(
            LegacyGuard::class,
            static fn ($c): LegacyGuard => new LegacyGuard(
                gate:       $c->make(SchoolStatusGate::class),
                secret:     $secret,
                now:        $now,
                openPolicy: $open,
            ),
        );

        $container->bindInternal(
            AuthService::class,
            static fn ($c): AuthService => new AuthService(
                accounts: $c->make(LegacyAccounts::class),
                guard:    $c->make(LegacyGuard::class),
            ),
        );

        $container->bindInternal(
            AdminService::class,
            static fn ($c): AdminService => new AdminService(
                guard:  $c->make(LegacyGuard::class),
                school: $c->make(SchoolRecords::class),
                admin:  $c->make(AdminRecords::class),
            ),
        );

        $container->bindInternal(
            ParentService::class,
            static fn ($c): ParentService => new ParentService(
                guard:         $c->make(LegacyGuard::class),
                accounts:      $c->make(LegacyAccounts::class),
                notifications: $c->make(FamilyNotifications::class),
                school:        $c->make(SchoolRecords::class),
            ),
        );

        $container->bindInternal(
            StudentService::class,
            static fn ($c): StudentService => new StudentService(
                guard:    $c->make(LegacyGuard::class),
                family:   $c->make(FamilyRecords::class),
                school:   $c->make(SchoolRecords::class),
                admin:    $c->make(AdminRecords::class),
                bus:      $c->make(BusRecords::class),
                accounts: $c->make(LegacyAccounts::class),
            ),
        );

        $container->bindInternal(
            DeviceService::class,
            static fn ($c): DeviceService => new DeviceService(
                guard:  $c->make(LegacyGuard::class),
                device: $c->make(DeviceRecords::class),
                school: $c->make(SchoolRecords::class),
                stock:  $c->make(StockSignatures::class),
                scans:  $c->make(ScanIntake::class),
            ),
        );

        $container->bindInternal(SessionEndpoints::class, static fn (): SessionEndpoints => new SessionEndpoints());

        // ── the published contract ───────────────────────────────────────────
        $container->bind(
            SchoolApiV1Contract::class,
            static fn (): SchoolApiV1Contract => new CatalogueService(),
        );
    }

    public function boot(HttpPipeline $http, CliPipeline $cli, WorkerPipeline $worker, EventBus $events): void
    {
        // No pipeline hooks and no event subscriptions. The routes are in module.json.
    }

    /**
     * Bind an Unwired default unless the project already bound an adapter.
     *
     * @param class-string $port
     * @param class-string $default
     */
    private static function port(ModuleContainer $container, string $port, string $default): void
    {
        if ($container->has($port)) {
            return;
        }

        $container->bindInternal($port, static fn (): object => new $default());
    }
}
