<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Application\Contracts;

/**
 * The school-admin app's own data: its notification history, the phones it
 * pushes to and their preferences, and the school calendar it shows.
 *
 * No sibling owns these. The calendar is the nearest match: `school.calendar`
 * publishes events, but the legacy `elimu_events` table carries an `owner_key`
 * that separates the admin's calendar from the web's, and the calendar contract
 * has no such scope, so it is not a drop-in. The notifier and its tables are
 * legacy-only (api/services/AdminNotifier.php).
 *
 * Reads answer the legacy's empty value; writes throw LegacyUnavailable.
 */
interface AdminRecords
{
    /**
     * Rows carry the legacy columns: `id, category, title, body, data` (the raw
     * JSON text or null), `is_seen` (0/1) and `created_ts` (Unix seconds or null).
     *
     * @return array{total: int, unseen: int, rows: list<array<string, mixed>>}
     */
    public function notifications(string $schoolId, int $page, int $pageSize, ?string $category): array;

    /**
     * Records an event for the school's admin and queues the push
     * (AdminNotifier::notify, api/services/AdminNotifier.php:99-124). The legacy
     * never lets this throw into a caller, so a service that calls it may treat a
     * failure as the legacy does.
     *
     * @param array<string, mixed> $data
     */
    public function notifyAdmin(string $schoolId, string $category, string $title, string $body, array $data): void;

    public function unseenCount(string $schoolId): int;

    /** @param list<int>|null $ids null marks every unseen row. Rows touched. */
    public function markNotificationsSeen(string $schoolId, ?array $ids): int;

    public function registerDevice(string $schoolId, string $token, string $platform): void;

    public function unregisterDevice(string $schoolId, string $token): void;

    /** The device's raw `prefs` JSON, or null when the device is not registered here. */
    public function devicePrefs(string $schoolId, string $token): ?string;

    /** Updates the prefs; inserts the device when it was not registered yet. */
    public function saveDevicePrefs(string $schoolId, string $token, string $platform, string $prefsJson): void;

    /** @return list<array<string, mixed>> events overlapping the range, owned by the admin */
    public function eventsBetween(string $schoolId, string $from, string $to): array;

    /** @return list<array<string, mixed>> events ending on or after the day */
    public function upcomingEvents(string $schoolId, string $fromDay, int $limit): array;

    /** @param array<string, mixed> $fields the validated event row. Returns the new id. */
    public function createEvent(string $schoolId, array $fields): int;

    /** False when no admin-owned event has that id. */
    public function updateEvent(string $schoolId, int $id, array $fields): bool;

    /** False when no admin-owned event has that id. */
    public function deleteEvent(string $schoolId, int $id): bool;
}
