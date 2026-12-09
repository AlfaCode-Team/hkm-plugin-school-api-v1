<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Tests\Support;

use AlfacodeTeam\Ground\Fakes\FrozenClock;
use AlfacodeTeam\PhpServicePlatform\Kernel\Container\CoreContainer;
use AlfacodeTeam\PhpServicePlatform\Kernel\Container\ModuleContainer;
use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Request;
use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Response;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\ClockPort;
use Plugins\SchoolApiV1\Provider;

/**
 * The module as the kernel builds it: a ModuleContainer in the module's scope,
 * the REAL Provider registered into it, and a kernel Request driven through a
 * controller resolved the way ExecuteStage resolves it (makeInScope).
 *
 * `$ports` are bound BEFORE the Provider runs. The Provider binds an Unwired
 * default only where nothing is bound (`has()`), so a test that wants a scripted
 * port passes it here and exercises the real wiring around it.
 *
 * The secret and the open-endpoint switch are set through the environment, the
 * way a deployment sets them: `env()` reads $_ENV first. {@see restoreEnvironment()}
 * puts back whatever was there, and every test calls it in tearDown.
 */
final class ModuleHarness
{
    public const SECRET = 'test-secret-for-the-harness-only';
    public const NOW    = '2026-11-12 10:00:00';

    /** @var array<string, mixed> */
    private static array $savedEnv = [];

    public readonly ModuleContainer $container;

    /** @param array<class-string, object> $ports */
    public function __construct(
        array $ports = [],
        string $secret = self::SECRET,
        string $open = 'allow',
        string $at = self::NOW,
        ?CoreContainer $core = null,
    ) {
        self::setEnvironment([
            'SCHOOL_API_V1_JWT_SECRET'     => $secret,
            'SCHOOL_API_V1_OPEN_ENDPOINTS' => $open,
        ]);

        $core ??= new CoreContainer();
        if (!$core->has(ClockPort::class)) {
            $core->instance(ClockPort::class, new FrozenClock($at));
        }

        $this->container = new ModuleContainer($core);
        $this->container->setScope('school.api_v1');

        foreach ($ports as $abstract => $fake) {
            $this->container->bindInternal($abstract, static fn (): object => $fake);
        }

        (new Provider())->register($this->container);
    }

    /** Runs one controller method on a kernel Request, as the pipeline would. */
    public function call(string $controller, string $method, Request $request): Response
    {
        $instance = $this->container->makeInScope($controller, 'school.api_v1');

        return $instance->{$method}($request);
    }

    public function service(string $class): object
    {
        return $this->container->makeInScope($class, 'school.api_v1');
    }

    public static function request(
        string $method,
        string $path,
        array $query = [],
        array $body = [],
        string $raw = '',
        array $headers = [],
    ): Request {
        return Request::build(strtoupper($method), $path, $headers, $query, $body, $raw);
    }

    /** A JSON body request. */
    public static function json(string $method, string $path, array $data, array $headers = []): Request
    {
        return self::request($method, $path, [], [], (string) json_encode($data), $headers + ['Content-Type' => 'application/json']);
    }

    /** A form-encoded request, the way a device posts. */
    public static function form(string $method, string $path, array $fields, array $query = [], array $headers = []): Request
    {
        return self::request(
            $method,
            $path,
            $query,
            $fields,
            '',
            $headers + ['Content-Type' => 'application/x-www-form-urlencoded'],
        );
    }

    /** `Authorization: Bearer …` for a token minted by this module. */
    public static function bearerHeader(string $token): array
    {
        return ['Authorization' => 'Bearer ' . $token];
    }

    /** The exact bytes the kernel's Response::json emits for a PHP value. */
    public static function encode(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';
    }

    public static function setEnvironment(array $vars): void
    {
        foreach ($vars as $key => $value) {
            if (!array_key_exists($key, self::$savedEnv)) {
                self::$savedEnv[$key] = $_ENV[$key] ?? null;
            }
            $_ENV[$key] = $value;
        }
    }

    public static function restoreEnvironment(): void
    {
        foreach (self::$savedEnv as $key => $value) {
            if ($value === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $value;
            }
        }
        self::$savedEnv = [];
    }
}
