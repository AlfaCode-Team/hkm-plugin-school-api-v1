<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Infrastructure\Defaults;

use Plugins\SchoolApiV1\Application\Contracts\FamilyNotifications;
use Plugins\SchoolApiV1\Application\Support\LegacyUnavailable;

/**
 * The alert history with no adapter bound. A family with no alerts reads an
 * empty page, which is exactly what the legacy answers for an empty table
 * (api/notifications/list.php:91-117). Marking as seen THROWS (see the port).
 */
final class UnwiredFamilyNotifications implements FamilyNotifications
{
    public function page(string $familyId, int $page, int $pageSize): array
    {
        return ['total' => 0, 'rows' => []];
    }

    public function markSeen(string $familyId, array $ids): int
    {
        throw LegacyUnavailable::for(FamilyNotifications::class, 'markSeen');
    }
}
