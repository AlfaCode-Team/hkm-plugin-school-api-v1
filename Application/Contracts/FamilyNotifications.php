<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Application\Contracts;

/**
 * A parent's in-app alert history (`family_notifications`).
 *
 * No sibling owns this table. Its writers are the legacy push dispatchers
 * (api/services/NotificationDispatcher.php) and the migration that creates it;
 * neither is a published contract of this family, so the read and the
 * mark-as-seen are a port the project binds.
 *
 * `rows` carry the legacy column names: `id, type, student_id, title, body,
 * is_seen, created_ts` (the Unix time of created_at), and `created_at` (the
 * database's own text, used when no timestamp is present).
 *
 * ── Unwired default ──────────────────────────────────────────────────────────
 * {@see \Plugins\SchoolApiV1\Infrastructure\Defaults\UnwiredFamilyNotifications}:
 * `page()` answers an empty history (total 0), which is what the legacy answers
 * for a family with no alerts. `markSeen()` THROWS: a read marked as seen that
 * was never stored would tell the parent it was read.
 */
interface FamilyNotifications
{
    /**
     * @return array{total: int, rows: list<array<string, mixed>>}
     */
    public function page(string $familyId, int $page, int $pageSize): array;

    /** @param list<int> $ids Rows touched. */
    public function markSeen(string $familyId, array $ids): int;
}
