<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Application\Support;

/**
 * What a service answers, before it is an HTTP response.
 *
 * Services return this, never a kernel Response: the kernel's rule is that
 * Application code is not handed transport objects. The controller converts it
 * with {@see \Plugins\SchoolApiV1\Infrastructure\Http\LegacyResponse}.
 *
 * Three kinds of body, because the legacy has three:
 *   json    — the usual `application/json` object or array
 *   html    — get_logs.php, a static HTML fragment
 *   silent  — a 200 with an empty body (save_user.php answers a non-POST with
 *             nothing at all)
 */
final readonly class LegacyReply
{
    /** @param array<string, mixed>|list<mixed>|object|string|null $body */
    private function __construct(
        public int $status,
        public string $kind,
        public mixed $body,
    ) {}

    /** @param array<string, mixed>|list<mixed>|object $body */
    public static function json(array|object $body, int $status = 200): self
    {
        return new self($status, 'json', $body);
    }

    /**
     * The legacy's own error envelope: `json_error()` in api/_bootstrap.php:61-67
     * — `{error, message}` plus `code` when one is given.
     */
    public static function error(int $status, string $message, ?string $code = null): self
    {
        $body = ['error' => $message, 'message' => $message];
        if ($code !== null) {
            $body['code'] = $code;
        }

        return new self($status, 'json', $body);
    }

    public static function html(string $html, int $status = 200): self
    {
        return new self($status, 'html', $html);
    }

    public static function silent(int $status = 200): self
    {
        return new self($status, 'silent', null);
    }
}
