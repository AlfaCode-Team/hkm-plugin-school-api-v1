<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Infrastructure\Defaults;

use Plugins\SchoolApiV1\Application\Contracts\AdminRecords;
use Plugins\SchoolApiV1\Application\Support\LegacyUnavailable;

/**
 * The admin app's data with no adapter bound. Reads answer the empty history
 * and calendar the legacy shows on a fresh school (admin/notifications.php,
 * admin/events.php). Every write THROWS, so a notification the admin marked as
 * read, a device the admin registered, or an event the admin saved is never
 * reported stored when it was not.
 */
final class UnwiredAdminRecords implements AdminRecords
{
    public function notifications(string $schoolId, int $page, int $pageSize, ?string $category): array
    {
        return ['total' => 0, 'unseen' => 0, 'rows' => []];
    }

    public function notifyAdmin(string $schoolId, string $category, string $title, string $body, array $data): void
    {
        throw LegacyUnavailable::for(AdminRecords::class, 'notifyAdmin');
    }

    public function unseenCount(string $schoolId): int
    {
        return 0;
    }

    public function markNotificationsSeen(string $schoolId, ?array $ids): int
    {
        throw LegacyUnavailable::for(AdminRecords::class, 'markNotificationsSeen');
    }

    public function registerDevice(string $schoolId, string $token, string $platform): void
    {
        throw LegacyUnavailable::for(AdminRecords::class, 'registerDevice');
    }

    public function unregisterDevice(string $schoolId, string $token): void
    {
        throw LegacyUnavailable::for(AdminRecords::class, 'unregisterDevice');
    }

    public function devicePrefs(string $schoolId, string $token): ?string
    {
        return null;
    }

    public function saveDevicePrefs(string $schoolId, string $token, string $platform, string $prefsJson): void
    {
        throw LegacyUnavailable::for(AdminRecords::class, 'saveDevicePrefs');
    }

    public function eventsBetween(string $schoolId, string $from, string $to): array
    {
        return [];
    }

    public function upcomingEvents(string $schoolId, string $fromDay, int $limit): array
    {
        return [];
    }

    public function createEvent(string $schoolId, array $fields): int
    {
        throw LegacyUnavailable::for(AdminRecords::class, 'createEvent');
    }

    public function updateEvent(string $schoolId, int $id, array $fields): bool
    {
        throw LegacyUnavailable::for(AdminRecords::class, 'updateEvent');
    }

    public function deleteEvent(string $schoolId, int $id): bool
    {
        throw LegacyUnavailable::for(AdminRecords::class, 'deleteEvent');
    }
}
