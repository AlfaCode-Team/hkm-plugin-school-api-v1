<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Infrastructure\Defaults;

use Plugins\SchoolApiV1\Application\Contracts\StockSignatures;
use Plugins\SchoolApiV1\Application\Support\LegacyUnavailable;

/**
 * Stock signatures with no adapter bound.
 *
 * nextPending() answers "nothing to do" (`{"pending": false}`), the answer the
 * gateway's poll already expects between two requests, so an unwired poll is a
 * harmless no-op. signatureRequest() answers null, which the legacy renders as
 * its own 404 "Demande introuvable." The verdict write THROWS, and the service
 * then answers the legacy's `server_error` 500, so the gateway keeps the verdict
 * and retries it.
 */
final class UnwiredStockSignatures implements StockSignatures
{
    public function nextPending(string $schoolId): ?array
    {
        return null;
    }

    public function signatureRequest(string $schoolId, string $signatureId): ?array
    {
        return null;
    }

    public function activeStudent(string $schoolId, string $studentId): ?array
    {
        return null;
    }

    public function recordVerdict(string $schoolId, string $signatureId, array $verdict): int
    {
        throw LegacyUnavailable::for(StockSignatures::class, 'recordVerdict');
    }
}
