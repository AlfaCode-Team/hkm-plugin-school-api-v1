<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolApiV1\Application\Services\AuthService;
use Plugins\SchoolApiV1\Application\Support\EndpointCatalogue;
use Plugins\SchoolApiV1\Tests\Support\PhpSource;

/**
 * THE CLAIMS ABOUT THE LEGACY, CHECKED AGAINST THE LEGACY.
 *
 * school-grading had nineteen stale citations, school-feed about twenty and
 * school-documents nine: every one a line number typed from memory. This suite
 * makes that impossible to leave behind. It checks:
 *
 *   1. every `file:line` citation in the plugin (code, tests, docs) is a registry
 *      key, and every registry key is still cited (both directions);
 *   2. every registry fragment is at its cited line or range;
 *   3. every frozen message string this port sends exists VERBATIM in the legacy;
 *   4. every endpoint's auth class is what its legacy file actually does;
 *   5. the token algorithm and the TTLs are the legacy's.
 */
final class LegacyClaimsTest extends TestCase
{
    private const LEGACY = '/Users/user/Documents/HKMCODE/PROJECTS/ElimuSystem/public/';

    /** A citation is `path.php:NN` or `path.php:NN-MM`, not preceded by a word or a slash. */
    private const CITATION = '/(?<![\w\/])((?:[\w.-]+\/)*[\w.-]+\.php):(\d+)(?:-(\d+))?/';

    /** @return array<string, string> */
    private function registry(): array
    {
        return require dirname(__DIR__) . '/Support/LegacyCitations.php';
    }

    /** @return list<string> every file the plugin's prose and code are measured over */
    private function citingFiles(): array
    {
        $root = dirname(__DIR__, 2);
        $out  = [];

        foreach (['Application', 'Domain', 'Infrastructure', 'API', 'tests', 'docs'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if (in_array($f->getExtension(), ['php', 'md'], true)) {
                    $out[] = $f->getPathname();
                }
            }
        }

        foreach (['Provider.php', 'README.md', 'CLAUDE.md', 'CHANGELOG.md'] as $file) {
            if (is_file($root . '/' . $file)) {
                $out[] = $root . '/' . $file;
            }
        }

        sort($out);

        return $out;
    }

    /** @return array<string, list<string>> citation key => files that cite it */
    private function citationsFound(): array
    {
        $found = [];

        foreach ($this->citingFiles() as $file) {
            // The registry itself quotes every key; it is the spec, not a citer.
            if (str_ends_with($file, 'tests/Support/LegacyCitations.php')) {
                continue;
            }

            if (!preg_match_all(self::CITATION, (string) file_get_contents($file), $m, PREG_SET_ORDER)) {
                continue;
            }

            foreach ($m as $hit) {
                $key = $hit[1] . ':' . $hit[2] . (isset($hit[3]) && $hit[3] !== '' ? '-' . $hit[3] : '');
                $found[$key][] = PhpSource::label($file);
            }
        }

        return $found;
    }

    // ── 1. both directions ───────────────────────────────────────────────────

    #[Test]
    public function every_citation_written_in_the_plugin_is_in_the_registry(): void
    {
        $registry = array_keys($this->registry());

        foreach ($this->citationsFound() as $cite => $where) {
            $this->assertContains($cite, $registry, 'cited but not registered (' . implode(', ', array_unique($where)) . ')');
        }
    }

    #[Test]
    public function every_registry_entry_is_still_cited_somewhere(): void
    {
        $found = array_keys($this->citationsFound());

        foreach (array_keys($this->registry()) as $cite) {
            $this->assertContains($cite, $found, "registered but no longer cited: {$cite}");
        }
    }

    // ── 2. the fragments ─────────────────────────────────────────────────────

    #[Test]
    public function every_fragment_is_at_its_cited_line_or_range(): void
    {
        foreach ($this->registry() as $cite => $fragment) {
            [$file, $from, $to] = self::parse($cite);

            $path = self::LEGACY . $file;
            $this->assertFileExists($path, "{$cite}: the legacy file does not exist");

            $lines = explode("\n", (string) file_get_contents($path));
            $this->assertLessThanOrEqual(count($lines), $to, "{$cite}: the range runs past the end of the file");

            $hit = false;
            for ($i = $from; $i <= $to; $i++) {
                if (str_contains($lines[$i - 1], $fragment)) {
                    $hit = true;
                    break;
                }
            }

            $this->assertTrue($hit, "{$cite} does not contain [{$fragment}]");
        }
    }

    // ── 3. the frozen strings ────────────────────────────────────────────────

    /** @return list<string> */
    private function legacyCorpus(): array
    {
        $text = '';
        $it   = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::LEGACY, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->getExtension() === 'php' || $f->getExtension() === 'html') {
                $text .= (string) file_get_contents($f->getPathname()) . "\n";
            }
        }

        return [$text];
    }

    /**
     * The string literals this port SENDS (the message bodies in the services), as
     * PHP reads them: a `'…'` or `"…"` literal in code, with its escapes resolved.
     *
     * @return list<string>
     */
    private function sentStrings(): array
    {
        $out = [];
        foreach (glob(dirname(__DIR__, 2) . '/Application/Services/*.php') ?: [] as $file) {
            foreach (token_get_all((string) file_get_contents($file)) as $t) {
                if (!is_array($t) || $t[0] !== T_CONSTANT_ENCAPSED_STRING) {
                    continue;
                }
                $literal = $t[1];
                $value   = $literal[0] === "'"
                    ? strtr(substr($literal, 1, -1), ['\\\'' => "'", '\\\\' => '\\'])
                    : stripcslashes(substr($literal, 1, -1));
                $out[] = $value;
            }
        }

        return array_values(array_unique($out));
    }

    #[Test]
    public function every_message_the_port_sends_exists_verbatim_in_the_legacy(): void
    {
        $corpus = $this->legacyCorpus()[0];

        // Only SENTENCES are messages. A key, a code or an identifier is not.
        $messages = array_filter(
            $this->sentStrings(),
            static fn (string $s): bool => strlen($s) >= 12 && str_contains($s, ' ') && preg_match('/\p{L}{3}/u', $s) === 1,
        );

        // The port's own sentences, with no legacy counterpart, and why each is ours.
        $ours = [
            // A port-only refusal for a sibling's out-of-window scan: the legacy stored it.
            // Its text is the sibling's (LegacyRefusal carries it), so it is not a literal here.
        ];

        // The legacy's database-error messages are `"SQL Error (Classes): " . $e->getMessage()`.
        // The port cannot reproduce the database's own text, so it sends the legacy's prefix
        // with the generic 500 text in place of the exception (PORT.md §4, deviation D-07).
        // The prefix is what is checked here; the suffix is the documented substitution.
        $generic = ' Erreur interne du serveur.';

        $missing = [];
        foreach ($messages as $m) {
            if (in_array($m, $ours, true)) {
                continue;
            }
            $probe = str_ends_with($m, $generic) ? substr($m, 0, -strlen($generic)) : $m;
            if (!str_contains($corpus, $probe)) {
                $missing[] = $m;
            }
        }

        $this->assertSame([], $missing, "sent messages absent from the legacy source:\n  " . implode("\n  ", $missing));
    }

    #[Test]
    public function every_key_the_services_emit_is_a_name_the_legacy_uses(): void
    {
        // The wire keys and the column names this port writes must be the legacy's. A key
        // spelt from memory (feedType for feeType) is invisible to a fake that shares the
        // spelling, so the names are checked against the legacy text itself.
        $corpus = $this->legacyCorpus()[0];

        $sql = [
            // api/stock_signature_confirm.php:124-160 writes these as SQL columns, unquoted.
            'device_ip'      => '/device_ip\s*=\s*:ip\b/',
            'failure_reason' => '/failure_reason\s*=\s*:fail\b/',
        ];

        $keys = [];
        foreach (glob(dirname(__DIR__, 2) . '/Application/Services/*.php') ?: [] as $file) {
            $code = PhpSource::codeOf($file);
            preg_match_all("/'([A-Za-z_][A-Za-z0-9_]*)'\\s*=>/", $code, $m);
            array_push($keys, ...$m[1]);
        }

        foreach (array_unique($keys) as $key) {
            if (isset($sql[$key])) {
                $this->assertMatchesRegularExpression($sql[$key], $corpus, "the legacy column {$key}");
                continue;
            }
            $this->assertMatchesRegularExpression(
                '/[\'"]' . preg_quote($key, '/') . '[\'"]/',
                $corpus,
                "the key '{$key}' is not a name the legacy uses",
            );
        }
    }

    // ── 4. the auth classes ──────────────────────────────────────────────────

    /** @return array<string, string> file => the legacy file's text */
    private static function legacyFile(string $file): string
    {
        $path = self::LEGACY . $file;
        self::assertFileExists($path);

        return (string) file_get_contents($path);
    }

    #[Test]
    public function an_open_endpoint_takes_no_token_in_its_own_file(): void
    {
        foreach (EndpointCatalogue::routed() as $e) {
            if ($e['auth'] !== 'none') {
                continue;
            }
            $text = self::legacyFile($e['file']);

            $this->assertDoesNotMatchRegularExpression('/\brequire_auth\s*\(/', $text, "{$e['path']} calls require_auth");
            $this->assertDoesNotMatchRegularExpression('/\bbearer_token\s*\(/', $text, "{$e['path']} reads a bearer token");
            $this->assertStringNotContainsString('$_SESSION', $text, "{$e['path']} reads the session");
        }
    }

    #[Test]
    public function a_session_endpoint_reads_the_session_and_nothing_else(): void
    {
        foreach (EndpointCatalogue::routed() as $e) {
            if ($e['auth'] !== 'session') {
                continue;
            }
            $text = self::legacyFile($e['file']);

            $this->assertStringContainsString('$_SESSION', $text, "{$e['path']} does not read the session");
            $this->assertDoesNotMatchRegularExpression('/\brequire_auth\s*\(/', $text, "{$e['path']} is bearer, not session");
        }
    }

    #[Test]
    public function a_bearer_or_admin_or_parent_endpoint_calls_the_guard(): void
    {
        foreach (EndpointCatalogue::routed() as $e) {
            if (!in_array($e['auth'], ['bearer', 'admin', 'parent'], true)) {
                continue;
            }
            $text = self::legacyFile($e['file']);

            $guarded = preg_match('/\brequire_auth\s*\(|\badmin_school\s*\(/', $text) === 1;
            $this->assertTrue($guarded, "{$e['path']} is declared {$e['auth']} but calls neither require_auth nor admin_school");
        }
    }

    #[Test]
    public function the_unauthenticated_endpoints_are_the_ten_the_security_review_lists(): void
    {
        $open = array_values(array_map(
            static fn (array $e): string => $e['path'],
            array_filter(EndpointCatalogue::routed(), static fn (array $e): bool => $e['auth'] === 'none'),
        ));

        sort($open);
        $this->assertSame([
            '/api/api.php',
            '/api/get_classes.php',
            '/api/get_students.php',
            '/api/save_arrival.php',
            '/api/save_attendance.php',
            '/api/save_fingerprint.php',
            '/api/save_user.php',
            '/api/stock_signature_confirm.php',
            '/api/stock_signature_pending.php',
            '/api/update_sync_status.php',
        ], $open);
        $this->assertCount(10, $open, 'ten routed entry points carry no authentication check');
    }

    // ── 5. the token ─────────────────────────────────────────────────────────

    #[Test]
    public function the_legacy_signs_with_hmac_sha256_over_header_dot_payload(): void
    {
        $text = self::legacyFile('api/_bootstrap.php');

        $this->assertStringContainsString("hash_hmac('sha256', \$signing, ELIMU_JWT_SECRET, true)", $text);
        $this->assertStringContainsString("['alg' => 'HS256', 'typ' => 'JWT']", $text);
        $this->assertStringContainsString("hash_hmac('sha256', \"\$h.\$p\", ELIMU_JWT_SECRET, true)", $text);
        $this->assertStringContainsString('hash_equals($expected, $s)', $text);
    }

    #[Test]
    public function the_port_pins_the_same_issuer_and_header(): void
    {
        $text = (string) file_get_contents(dirname(__DIR__, 2) . '/Domain/Session/LegacyJwt.php');

        $this->assertStringContainsString("public const ISSUER = 'elimu-api';", $text);
        $this->assertStringContainsString("['alg' => 'HS256', 'typ' => 'JWT']", $text);
    }

    #[Test]
    public function the_ttls_are_the_legacy_ttls(): void
    {
        $text = self::legacyFile('api/_bootstrap.php');

        $this->assertStringContainsString("define('ELIMU_ACCESS_TTL', 60 * 60);", $text);
        $this->assertStringContainsString("define('ELIMU_REFRESH_TTL', 60 * 60 * 24 * 30);", $text);
        $this->assertSame(60 * 60, AuthService::ACCESS_TTL);
        $this->assertSame(60 * 60 * 24 * 30, AuthService::REFRESH_TTL);
    }

    #[Test]
    public function the_legacy_falls_back_to_a_committed_secret_and_this_port_does_not(): void
    {
        // The finding (PORT.md §3): a deployment that leaves the variable unset signs
        // with a literal that is in the repository. The name is checked, not the value.
        $this->assertMatchesRegularExpression(
            "/getenv\\('ELIMU_JWT_SECRET'\\)\\s*\\?:\\s*'dev-only/",
            self::legacyFile('api/_bootstrap.php'),
        );

        $this->assertStringNotContainsString(
            'dev-only',
            (string) file_get_contents(dirname(__DIR__, 2) . '/Application/Services/LegacyGuard.php'),
        );
    }

    /** @return array{0: string, 1: int, 2: int} */
    private static function parse(string $cite): array
    {
        if (!preg_match('/^(.+?):(\d+)(?:-(\d+))?$/', $cite, $m)) {
            self::fail("unparseable citation {$cite}");
        }

        $from = (int) $m[2];

        return [$m[1], $from, isset($m[3]) && $m[3] !== '' ? (int) $m[3] : $from];
    }
}
