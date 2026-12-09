<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Tests\Integration;

use AlfacodeTeam\Ground\Fakes\FrozenClock;
use AlfacodeTeam\PhpServicePlatform\Kernel\Container\CoreContainer;
use AlfacodeTeam\PhpServicePlatform\Kernel\Container\ModuleContainer;
use AlfacodeTeam\PhpServicePlatform\Kernel\Exceptions\ScopeViolationException;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\ClockPort;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolApiV1\API\Contracts\SchoolApiV1Contract;
use Plugins\SchoolApiV1\Application\Contracts\LegacyAccounts;
use Plugins\SchoolApiV1\Application\Contracts\ScanIntake;
use Plugins\SchoolApiV1\Application\Contracts\SchoolStatusGate;
use Plugins\SchoolApiV1\Application\Services\AuthService;
use Plugins\SchoolApiV1\Application\Support\EndpointCatalogue;
use Plugins\SchoolApiV1\Infrastructure\Adapters\AttendanceScanIntake;
use Plugins\SchoolApiV1\Infrastructure\Defaults\UnwiredLegacyAccounts;
use Plugins\SchoolApiV1\Infrastructure\Defaults\UnwiredScanIntake;
use Plugins\SchoolApiV1\Infrastructure\Defaults\UnwiredSchoolStatusGate;
use Plugins\SchoolApiV1\Provider;
use Plugins\SchoolApiV1\Tests\Support\FakeLegacy;
use Plugins\SchoolApiV1\Tests\Support\ModuleHarness;
use Plugins\SchoolAttendance\API\Contracts\SchoolAttendanceContract;

/**
 * THE SEAMS: `module.json` against the Provider, the Provider against a real
 * container, the catalogue against the routes, and the published contract
 * against what implements it. A mismatch here is silent to the kernel, which
 * believes the manifest, so the only thing that catches it is a test.
 */
final class ContractWiringTest extends TestCase
{
    /** @return array<string, mixed> */
    private function manifest(): array
    {
        return (array) json_decode(
            (string) file_get_contents(dirname(__DIR__, 2) . '/module.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    protected function tearDown(): void
    {
        ModuleHarness::restoreEnvironment();
        parent::tearDown();
    }

    #[Test]
    public function the_provider_mirrors_the_manifest(): void
    {
        $manifest = $this->manifest();
        $provider = new Provider();

        $this->assertSame($manifest['solves'], $provider->solves());
        $this->assertSame($manifest['requires'], $provider->requires());
$this->assertSame([SchoolApiV1Contract::class], $manifest['exposes']);
    }

    #[Test]
    public function the_manifest_requires_the_one_sibling_it_really_calls(): void
    {
        $this->assertSame(['school.attendance'], $this->manifest()['requires']);
    }

    #[Test]
    public function the_manifest_declares_exactly_the_two_settings_the_provider_reads(): void
    {
        $config = $this->manifest()['config'];

        $this->assertSame(['SCHOOL_API_V1_JWT_SECRET', 'SCHOOL_API_V1_OPEN_ENDPOINTS'], array_column($config, 'key'));
        $this->assertTrue($config[0]['required'], 'the secret is required, with no default');
        $this->assertFalse($config[1]['required']);
        $this->assertSame('allow', $config[1]['default'], 'the legacy posture is the default');
    }

    #[Test]
    public function the_routes_are_exactly_the_catalogue_routed_at_get_and_post(): void
    {
        $fromManifest = array_map(
            static fn (array $r): string => "{$r['method']} {$r['path']} {$r['handler']}",
            $this->manifest()['routes'],
        );

        $expected = [];
        foreach (EndpointCatalogue::routed() as $e) {
            foreach ($e['methods'] as $m) {
                $expected[] = "{$m} {$e['path']} {$e['handler']}";
            }
        }

        sort($fromManifest);
        sort($expected);
        $this->assertSame($expected, $fromManifest);
        $this->assertCount(92, $fromManifest, '46 routed entry points, each at GET and POST');
    }

    #[Test]
    public function no_route_path_is_declared_twice_at_the_same_method(): void
    {
        $keys = array_map(static fn (array $r): string => "{$r['method']} {$r['path']}", $this->manifest()['routes']);

        $this->assertSame(count($keys), count(array_unique($keys)));
    }

    #[Test]
    public function every_route_handler_is_a_public_method_of_a_real_controller(): void
    {
        foreach ($this->manifest()['routes'] as $route) {
            [$class, $method] = explode('@', $route['handler']);

            $this->assertTrue(class_exists($class), $class);
            $reflection = new \ReflectionMethod($class, $method);
            $this->assertTrue($reflection->isPublic(), $route['handler']);
            $this->assertSame(1, $reflection->getNumberOfRequiredParameters(), "{$route['handler']} takes the Request");
        }
    }

    #[Test]
    public function the_published_contract_resolves_from_outside_the_module(): void
    {
        $container = new ModuleContainer(new CoreContainer());
        $container->setScope('school.api_v1');
        (new Provider())->register($container);

        $this->assertCount(47, $container->make(SchoolApiV1Contract::class)->catalogue());
    }

    #[Test]
    public function an_internal_service_is_not_reachable_from_outside_the_module(): void
    {
        $container = new ModuleContainer(new CoreContainer());
        $container->setScope('school.api_v1');
        (new Provider())->register($container);

        $this->expectException(ScopeViolationException::class);
        $container->make(AuthService::class);
    }

    #[Test]
    public function with_nothing_bound_every_narrow_port_is_its_unwired_default(): void
    {
        $container = new ModuleContainer(new CoreContainer());
        $container->setScope('school.api_v1');
        (new Provider())->register($container);

        $this->assertInstanceOf(UnwiredLegacyAccounts::class, $container->makeInScope(LegacyAccounts::class, 'school.api_v1'));
        $this->assertInstanceOf(UnwiredSchoolStatusGate::class, $container->makeInScope(SchoolStatusGate::class, 'school.api_v1'));
        $this->assertInstanceOf(UnwiredScanIntake::class, $container->makeInScope(ScanIntake::class, 'school.api_v1'));
    }

    #[Test]
    public function a_bound_adapter_wins_over_the_default(): void
    {
        $fake = new FakeLegacy();
        $container = new ModuleContainer(new CoreContainer());
        $container->setScope('school.api_v1');
        $container->bindInternal(LegacyAccounts::class, static fn (): object => $fake);

        (new Provider())->register($container);

        $this->assertSame($fake, $container->makeInScope(LegacyAccounts::class, 'school.api_v1'));
    }

    #[Test]
    public function the_real_scan_adapter_is_bound_only_when_the_attendance_contract_resolves(): void
    {
        $core = new CoreContainer();
        $core->instance(ClockPort::class, new FrozenClock());
        $core->instance(SchoolAttendanceContract::class, $this->createStub(SchoolAttendanceContract::class));

        $container = new ModuleContainer($core);
        $container->setScope('school.api_v1');
        (new Provider())->register($container);

        $this->assertInstanceOf(AttendanceScanIntake::class, $container->makeInScope(ScanIntake::class, 'school.api_v1'));
    }

    #[Test]
    public function the_secret_reaches_the_guard_only_from_the_environment(): void
    {
        $h = new ModuleHarness(secret: 'set-by-the-deployment');
        $guard = $h->service(\Plugins\SchoolApiV1\Application\Services\LegacyGuard::class);

        $token = $guard->issue(['sub' => 'x', 'typ' => 'access'], 60);

        $this->assertNotNull($guard->decode($token));
        $this->assertNull(\Plugins\SchoolApiV1\Domain\Session\LegacyJwt::decode($token, 'another', $guard->now()));
    }
}
