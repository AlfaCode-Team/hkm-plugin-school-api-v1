<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolApiV1\Tests\Support\PhpSource;

/**
 * THE INVARIANTS, MEASURED OVER THE CODE.
 *
 * Every sweep runs over {@see PhpSource::codeOf()}: comments and docblocks are
 * blanked, string literals are kept (a SQL string in a literal is still SQL).
 * The docblocks quote the legacy SQL on purpose, so a sweep over raw bytes would
 * fail on the documentation it exists to encourage.
 */
final class GuardrailsTest extends TestCase
{
    /** The legacy's committed development secret. The name, not the value, is checked. */
    private const LEGACY_FALLBACK_PREFIX = 'dev-only-change-me';

    #[Test]
    public function no_sql_appears_anywhere_in_the_code(): void
    {
        // The module issues NO SQL. A port that needs a row asks a sibling or a
        // project adapter. String literals are measured too: SQL in a literal is SQL.
        $forbidden = '/\b(?:SELECT\s+[\w*]|INSERT\s+INTO|UPDATE\s+\w+\s+SET|DELETE\s+FROM|WHERE\s+\w+\s*(?:=|<>|IN\s*\(|LIKE)|ON\s+DUPLICATE\s+KEY|ON\s+CONFLICT)/i';

        foreach (PhpSource::files() as $file) {
            $this->assertDoesNotMatchRegularExpression($forbidden, PhpSource::codeOf($file), PhpSource::label($file));
        }
    }

    #[Test]
    public function no_database_handle_is_named_or_used(): void
    {
        $forbidden = ['PDO', '->prepare(', '->execute(', '->queryOne(', 'DatabasePort', 'TransactionManager', 'RequestConnection'];

        foreach (PhpSource::files() as $file) {
            $code = PhpSource::codeOf($file);
            foreach ($forbidden as $token) {
                $this->assertStringNotContainsString($token, $code, PhpSource::label($file) . " names {$token}");
            }
        }
    }

    #[Test]
    public function no_tenant_scope_is_stored_or_named(): void
    {
        // `school_id` is the LEGACY'S FIELD NAME on the rows it returns, and the
        // legacy's parameter name, so it is read, never written as a scope column.
        // What this forbids is the scope machinery itself.
        foreach (PhpSource::files() as $file) {
            $code = PhpSource::codeOf($file);
            foreach (['SchoolScope', 'tenant_id', 'tenantId', 'site_id'] as $forbidden) {
                $this->assertStringNotContainsString($forbidden, $code, PhpSource::label($file) . " names {$forbidden}");
            }
        }
    }

    #[Test]
    public function the_module_stores_nothing(): void
    {
        $this->assertSame([], glob(dirname(__DIR__, 2) . '/database/migrations/*.php') ?: [], 'no migration');
    }

    #[Test]
    public function nothing_reads_a_superglobal(): void
    {
        // Identity comes from the request, and the request from the kernel. A
        // superglobal would read a different request in a long-running worker.
        foreach (PhpSource::files() as $file) {
            $this->assertDoesNotMatchRegularExpression(
                '/\$_(?:SESSION|GET|POST|REQUEST|COOKIE|SERVER|FILES|ENV)\b/',
                PhpSource::codeOf($file),
                PhpSource::label($file),
            );
        }
    }

    #[Test]
    public function the_environment_is_read_only_by_the_provider_and_only_for_declared_keys(): void
    {
        $declared = array_map(
            static fn (array $c): string => (string) $c['key'],
            json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/module.json'), true, flags: JSON_THROW_ON_ERROR)['config'],
        );

        foreach (PhpSource::files() as $file) {
            $code = PhpSource::codeOf($file);
            if (!preg_match_all("/\\b(?:getenv|env)\\s*\\(\\s*'([A-Z0-9_]+)'/", $code, $m)) {
                continue;
            }

            $this->assertSame(
                'Provider.php',
                basename($file),
                PhpSource::label($file) . ' reads the environment; only the Provider may',
            );
            foreach ($m[1] as $key) {
                $this->assertContains($key, $declared, "{$key} is read but not declared in module.json config[]");
            }
        }
    }

    #[Test]
    public function the_legacy_fallback_secret_is_not_reproduced(): void
    {
        foreach (PhpSource::files() as $file) {
            $this->assertStringNotContainsString(
                self::LEGACY_FALLBACK_PREFIX,
                PhpSource::codeOf($file),
                PhpSource::label($file) . ' contains the legacy fallback secret',
            );
        }
    }

    #[Test]
    public function the_domain_imports_nothing_outside_itself(): void
    {
        $files = glob(dirname(__DIR__, 2) . '/Domain/*/*.php') ?: [];
        $this->assertGreaterThanOrEqual(5, count($files), 'the Domain files this rule is measured over');

        foreach ($files as $file) {
            foreach ($this->useStatements($file) as $import) {
                $this->assertStringStartsWith(
                    'Plugins\\SchoolApiV1\\Domain\\',
                    $import,
                    PhpSource::label($file) . " imports {$import}",
                );
            }
        }
    }

    #[Test]
    public function application_code_never_holds_an_http_object(): void
    {
        $this->assertNotEmpty(glob(dirname(__DIR__, 2) . '/Application/*/*.php') ?: []);

        // The kernel's rule: a service is not handed a transport object. Services
        // answer LegacyReply; the controller converts it.
        foreach (glob(dirname(__DIR__, 2) . '/Application/*/*.php') ?: [] as $file) {
            foreach ($this->useStatements($file) as $import) {
                $this->assertDoesNotMatchRegularExpression(
                    '/Kernel\\\\Http\\\\(?:Request|Response)$/',
                    $import,
                    PhpSource::label($file) . " imports {$import}",
                );
            }
        }
    }

    #[Test]
    public function every_controller_method_is_at_most_three_statements(): void
    {
        // CLAUDE.md: a controller is DTO → service → Response. Three lines, at most.
        foreach (glob(dirname(__DIR__, 2) . '/Infrastructure/Http/Controllers/*.php') ?: [] as $file) {
            $code = PhpSource::codeOf($file);
            preg_match_all('/public function \w+\([^)]*\): Response\s*\{(.*?)\n    \}/s', $code, $bodies);

            $this->assertNotEmpty($bodies[1], PhpSource::label($file));
            foreach ($bodies[1] as $body) {
                $lines = array_values(array_filter(array_map('trim', explode("\n", $body)), static fn (string $l): bool => $l !== ''));
                $this->assertLessThanOrEqual(3, count($lines), PhpSource::label($file) . ' method body: ' . implode(' ', $lines));
            }
        }
    }

    #[Test]
    public function no_helper_names_the_legacy_session_or_a_superglobal_as_an_identity(): void
    {
        foreach (PhpSource::files() as $file) {
            $this->assertDoesNotMatchRegularExpression('/\bsession_start\s*\(/', PhpSource::codeOf($file), PhpSource::label($file));
        }
    }

    /** @return list<string> the fully-qualified names this file imports */
    private function useStatements(string $file): array
    {
        preg_match_all('/^use\s+([\w\\\\]+)(?:\s+as\s+\w+)?;/m', PhpSource::codeOf($file), $m);

        return $m[1];
    }
}
