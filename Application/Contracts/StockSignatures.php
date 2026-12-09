<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Application\Contracts;

/**
 * Stock hand-over signatures: a fingerprint-verified receipt of an item.
 *
 * No sibling owns stock (`school.*` has no stocks plugin in this workspace), so
 * the request lifecycle, the roster the gateway matches against and the
 * movement mirror are a port the project binds.
 *
 * Reads answer the legacy's empty value; the single write throws
 * LegacyUnavailable, so a verdict the desktop gateway reported is never
 * acknowledged as stored when it was not.
 */
interface StockSignatures
{
    /**
     * The oldest pending request of the school, as the gateway's poll needs it:
     * `signature_id, mode, subject_type, subject_id, subject_name, summary,
     * threshold, expires_in`, then `enrolled` and either `subjects` plus `roster`
     * (identify mode) or `templates` (verify mode). Null when nothing is pending.
     *
     * An implementation expires overdue requests before it reads. That write is
     * part of this read, and it belongs in the adapter, not here.
     *
     * @return array<string, mixed>|null
     */
    public function nextPending(string $schoolId): ?array;

    /** @return array{mode: string, threshold: int, status: string}|null */
    public function signatureRequest(string $schoolId, string $signatureId): ?array;

    /** @return array{student_uniqid: string, full_name: string, class: string}|null an ACTIVE student only */
    public function activeStudent(string $schoolId, string $studentId): ?array;

    /**
     * Resolves a PENDING request, and only a pending one. Returns the number of
     * rows changed: 0 means the request was already resolved, cancelled or expired.
     *
     * @param array<string, mixed> $verdict
     */
    public function recordVerdict(string $schoolId, string $signatureId, array $verdict): int;
}
