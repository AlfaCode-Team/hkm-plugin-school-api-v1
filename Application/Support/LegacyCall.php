<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Application\Support;

/**
 * One request, read the way the legacy file read it.
 *
 * The legacy endpoints do not agree on where a value lives, and the port has to
 * keep the disagreement, because a client depends on it:
 *
 *   - `json()`    — `api/_bootstrap.php` json_body(): the raw body, decoded
 *                   whatever the Content-Type says.
 *   - `form()`    — `$_POST`: populated only by a POST whose Content-Type is a
 *                   form. A JSON body leaves it empty, so `save_attendance.php`
 *                   answers "Missing required fields" to a JSON client. That 400
 *                   is the wire contract.
 *   - `query()`   — `$_GET`.
 *   - `request()` — `$_REQUEST`: the query, overridden by the form (PHP's default
 *                   `request_order` is "GP").
 *
 * `origin` is the `scheme://host` the legacy builds its absolute URLs from: the
 * photos and logos under `/assets/` (api/student/_student_repo.php:34-38), and the bulletin
 * PDFs (api/student/_student_repo.php:800-803). It comes from the Host header, which a client
 * chooses; the port mirrors that (PORT.md §4) rather than hiding it.
 *
 * Built by the controller's reader from the kernel Request. Nothing here reads a
 * superglobal. The class is a plain value so a test can construct any shape.
 */
final readonly class LegacyCall
{
    public const DEFAULT_ORIGIN = 'http://localhost';

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $form
     * @param array<string, mixed> $json
     */
    public function __construct(
        public string $method,
        public ?string $authorization,
        public array $query,
        public array $form,
        public array $json,
        public string $raw,
        public string $origin = self::DEFAULT_ORIGIN,
    ) {}

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $form
     */
    public static function of(
        string $method,
        ?string $authorization = null,
        array $query = [],
        array $form = [],
        string $raw = '',
        string $origin = self::DEFAULT_ORIGIN,
    ): self {
        $decoded = $raw === '' ? [] : json_decode($raw, true);

        return new self(
            strtoupper($method),
            $authorization,
            $query,
            $form,
            is_array($decoded) ? $decoded : [],
            $raw,
            $origin,
        );
    }

    /**
     * api/_bootstrap.php:184-204 bearer_token(): `/^Bearer\s+(.+)$/i` over the
     * trimmed header, then the captured token trimmed. Copied rather than taken
     * from the kernel's Request::bearerToken(), which accepts a different grammar
     * (one space, comma-truncated) and so would answer some header values
     * differently from the phones that sent them.
     */
    public function bearerToken(): ?string
    {
        $header = trim((string) $this->authorization);

        if (preg_match('/^Bearer\s+(.+)$/i', $header, $m) === 1) {
            return trim($m[1]);
        }

        return null;
    }

    public function get(string $key): mixed
    {
        return $this->query[$key] ?? null;
    }

    public function post(string $key): mixed
    {
        return $this->form[$key] ?? null;
    }

    /** `$_REQUEST`: the form wins over the query for the same key. */
    public function request(string $key): mixed
    {
        return $this->form[$key] ?? $this->query[$key] ?? null;
    }

    public function body(string $key): mixed
    {
        return $this->json[$key] ?? null;
    }

    public function isMethod(string $method): bool
    {
        return $this->method === strtoupper($method);
    }

    /** `student_asset_url()` — api/student/_student_repo.php:34-38. */
    public function assetUrl(string $relativeFromAssets): string
    {
        return $this->origin . '/assets/' . ltrim($relativeFromAssets, '/');
    }

    /** The origin-relative file URL of api/student/_student_repo.php:800-803. */
    public function originUrl(string $path): string
    {
        return $this->origin . '/' . ltrim($path, '/');
    }

    /**
     * The `(string)` cast the legacy applies to a request value. An array becomes
     * the literal "Array" in PHP, so the port reproduces that.
     */
    public static function str(mixed $value): string
    {
        if (is_array($value)) {
            return 'Array';
        }

        return (string) $value;
    }

    /**
     * PHP's `empty()` and `!$x` — the test the legacy applies to every guard.
     * `'0'` is EMPTY in PHP, and so are `0`, `0.0`, `false`, `null`, `''` and `[]`.
     * A port that used `=== ''` would accept a device that sent `"0"` where the
     * legacy refused it.
     */
    public static function empty(mixed $value): bool
    {
        return $value === null || $value === false || $value === '' || $value === '0'
            || $value === 0 || $value === 0.0 || $value === [];
    }
}
