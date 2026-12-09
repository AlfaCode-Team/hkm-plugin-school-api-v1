<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Application\Contracts;

/**
 * The school row a single-school token belongs to, for the tenant gate.
 *
 * The legacy refuses a bearer call when the school behind the token is
 * suspended (api/_bootstrap.php:381-387). This port answers which school that
 * is. A parent's token is NOT resolved here, on purpose: a parent's children
 * may sit at different schools, so the parent is gated per child (see
 * StudentService), exactly as the legacy does.
 *
 * ── Unwired default: PERMISSIVE, and this is a security decision ─────────────
 * Answers null: "nothing to enforce", the legacy's own rule for an unresolvable
 * school (school_status_vocab.php:90-95 and api/_bootstrap.php:256-258). The
 * consequence in a deployment that wires no adapter is that a SUSPENDED school
 * keeps its tokens working until the project binds an adapter. PORT.md §5 says so
 * and names the adapter to write.
 */
interface SchoolStatusGate
{
    /**
     * @return array{school_id: string, school_name: ?string, status: ?string, school_logo: ?string, school_email: ?string, city: ?string, country: ?string}|null
     */
    public function schoolRowFor(string $role, string $sub): ?array;
}
