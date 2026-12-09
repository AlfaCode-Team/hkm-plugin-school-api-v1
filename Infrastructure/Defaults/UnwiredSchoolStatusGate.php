<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Infrastructure\Defaults;

use Plugins\SchoolApiV1\Application\Contracts\SchoolStatusGate;

/**
 * The tenant gate with no adapter bound. Answers null, so nothing is enforced.
 *
 * This is the legacy's own permissive answer for a school it cannot resolve
 * (api/_bootstrap.php:256-258 and school_status_vocab.php:90-95). It is NOT a
 * safe default for a deployment that suspends schools: until an adapter is
 * bound, a suspended school's tokens keep working. PORT.md §5 is the warning,
 * and the Provider does not hide it.
 */
final class UnwiredSchoolStatusGate implements SchoolStatusGate
{
    public function schoolRowFor(string $role, string $sub): ?array
    {
        return null;
    }
}
