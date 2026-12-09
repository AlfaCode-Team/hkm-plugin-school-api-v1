<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Application\Services;

use Plugins\SchoolApiV1\Application\Contracts\FamilyNotifications;
use Plugins\SchoolApiV1\Application\Contracts\LegacyAccounts;
use Plugins\SchoolApiV1\Application\Contracts\SchoolRecords;
use Plugins\SchoolApiV1\Application\Support\LegacyCall;
use Plugins\SchoolApiV1\Application\Support\LegacyReply;

/**
 * The parent's alert history, the notification token, and the presence identity
 * the mobile app writes into the super-admin Live view.
 *
 * Mirrors `api/notifications/list.php`, `register.php`, `seen.php` and
 * `api/presence/me.php`. Every one needs a bearer token (`require_auth()`).
 */
final class ParentService
{
    /** api/notifications/list.php:43-46 — every type the NotificationDispatcher emits. */
    private const KNOWN_TYPES = [
        'arrival', 'departure', 'payment', 'message', 'score', 'post',
        'status', 'bulletin', 'delay', 'profile', 'class', 'registration',
        'busboarded', 'busdropped', 'announcement',
    ];

    public function __construct(
        private readonly LegacyGuard $guard,
        private readonly LegacyAccounts $accounts,
        private readonly FamilyNotifications $notifications,
        private readonly SchoolRecords $school,
    ) {}

    /** GET api/notifications/list.php?page=&pageSize= */
    public function list(LegacyCall $call): LegacyReply
    {
        if (!$call->isMethod('GET')) {
            return LegacyReply::error(405, 'Méthode non autorisée.', 'method_not_allowed');
        }
        $auth = $this->guard->requireAuth($call);
        if ($auth instanceof LegacyReply) {
            return $auth;
        }

        $familyId = (string) ($auth['sub'] ?? '');
        $page     = max(1, (int) ($call->get('page') ?? 1));
        $pageSize = max(1, min(50, (int) ($call->get('pageSize') ?? 20)));

        try {
            $listed = $this->notifications->page($familyId, $page, $pageSize);

            $items = array_map(static fn (array $r): array => [
                'id'         => (string) $r['id'],
                'type'       => self::normalizeType((string) ($r['type'] ?? 'message')),
                'studentId'  => (string) ($r['student_id'] ?? ''),
                'title'      => (string) ($r['title'] ?? ''),
                'body'       => (string) ($r['body'] ?? ''),
                'created_at' => !empty($r['created_ts'])
                    ? gmdate('c', (int) $r['created_ts'])
                    : (string) ($r['created_at'] ?? ''),
                'is_seen'    => (bool) ((int) ($r['is_seen'] ?? 0)),
            ], $listed['rows']);

            return LegacyReply::json([
                'items'    => $items,
                'page'     => $page,
                'pageSize' => $pageSize,
                'total'    => (int) $listed['total'],
            ]);
        } catch (\Throwable) {
            return AuthService::internal();
        }
    }

    /** POST api/notifications/register.php — { fcm_device_token | token, platform } */
    public function register(LegacyCall $call): LegacyReply
    {
        if (!$call->isMethod('POST')) {
            return LegacyReply::error(405, 'Méthode non autorisée.', 'method_not_allowed');
        }
        $auth = $this->guard->requireAuth($call);
        if ($auth instanceof LegacyReply) {
            return $auth;
        }

        $familyId = (string) ($auth['sub'] ?? '');
        $token    = trim(LegacyCall::str($call->body('fcm_device_token') ?? $call->body('token') ?? ''));

        $platform = strtolower(trim(LegacyCall::str($call->body('platform') ?? '')));
        if (!in_array($platform, ['ios', 'android'], true)) {
            $platform = 'android';
        }

        if ($token === '') {
            return LegacyReply::error(400, 'Jeton de l’appareil manquant.', 'missing_device_token');
        }

        try {
            $rows = $this->accounts->registerDeviceToken($familyId, $token, $platform);
        } catch (\Throwable) {
            return AuthService::internal();
        }

        return LegacyReply::json([
            'success'    => true,
            'message'    => 'Appareil enregistré pour les notifications.',
            'syncedRows' => $rows,
        ]);
    }

    /** POST api/notifications/seen.php — { id | ids } */
    public function seen(LegacyCall $call): LegacyReply
    {
        if (!$call->isMethod('POST')) {
            return LegacyReply::error(405, 'Méthode non autorisée.', 'method_not_allowed');
        }
        $auth = $this->guard->requireAuth($call);
        if ($auth instanceof LegacyReply) {
            return $auth;
        }

        $familyId = (string) ($auth['sub'] ?? '');

        // `$body['ids'] ?? $body['id'] ?? null`, then scalar-or-array to a list.
        $raw = $call->body('ids') ?? $call->body('id') ?? null;
        if (!is_array($raw)) {
            $raw = $raw === null ? [] : [$raw];
        }

        $ids = [];
        foreach ($raw as $value) {
            $n = (int) $value;
            if ($n > 0 && !in_array($n, $ids, true)) {
                $ids[] = $n;
            }
        }

        if ($ids === []) {
            return LegacyReply::error(400, 'Aucun identifiant de notification fourni.', 'missing_ids');
        }

        try {
            $updated = $this->notifications->markSeen($familyId, $ids);
        } catch (\Throwable) {
            return AuthService::internal();
        }

        return LegacyReply::json(['success' => true, 'updated' => $updated]);
    }

    /** GET api/presence/me.php */
    public function presence(LegacyCall $call): LegacyReply
    {
        if (!$call->isMethod('GET')) {
            return LegacyReply::error(405, 'Méthode non autorisée.', 'method_not_allowed');
        }
        $auth = $this->guard->requireAuth($call);
        if ($auth instanceof LegacyReply) {
            return $auth;
        }

        $role = strtolower(trim((string) ($auth['role'] ?? '')));
        $sub  = (string) ($auth['sub'] ?? '');

        $userType = $role;
        $userId   = '';
        $userName = '';
        $schoolId = null;

        try {
            switch ($role) {
                case 'parent':
                case 'family':
                    $userType = 'parent';
                    $userId   = 'P_' . $sub;
                    $row      = $this->accounts->familyAccount($sub) ?? [];
                    $userName = (string) ($row['parent_name'] ?? '') ?: 'Parent';
                    $schoolId = $row['school_id'] ?? null;
                    break;

                case 'teacher':
                    $userId   = 'T_' . $sub;
                    $ident    = $this->accounts->principalIdentity('teacher', $sub) ?? [];
                    $userName = (string) ($ident['name'] ?? '') ?: 'Teacher';
                    $schoolId = $ident['school_id'] ?? null;
                    break;

                case 'super_admin':
                    $userId   = 'SA_' . $sub;
                    $ident    = $this->accounts->principalIdentity('super_admin', $sub) ?? [];
                    $userName = (string) ($ident['name'] ?? '') ?: 'Super Admin';
                    break;

                default:
                    // admin / accountant / receptionist: `sub` is the school id.
                    $schoolId = $sub;
                    $userId   = strtoupper(substr($role, 0, 1)) . '_' . $sub;
                    break;
            }
        } catch (\Throwable) {
            return AuthService::internal();
        }

        $school = $this->schoolOrEmpty($schoolId === null ? null : (string) $schoolId);

        if ($userName === '') {
            $userName = (string) ($school['school_name'] ?? '') ?: ucfirst($role);
        }

        return LegacyReply::json([
            'userId'     => $userId,
            'userType'   => $userType,
            'userName'   => $userName,
            'schoolId'   => $schoolId !== null ? (string) $schoolId : '',
            'schoolName' => (string) ($school['school_name'] ?? ''),
            'city'       => (string) ($school['city'] ?? ''),
            'country'    => (string) ($school['country'] ?? ''),
        ]);
    }

    /**
     * `school_row()` (api/_bootstrap.php:294-312): a missing id, or a failed lookup,
     * is an empty row, never an error.
     *
     * @return array<string, mixed>
     */
    private function schoolOrEmpty(?string $schoolId): array
    {
        if ($schoolId === null || $schoolId === '') {
            return [];
        }

        try {
            return $this->school->schoolRow($schoolId) ?? [];
        } catch (\Throwable) {
            return [];
        }
    }

    /** api/notifications/list.php:36-48 — anything unknown becomes `message`. */
    private static function normalizeType(string $raw): string
    {
        $t = strtolower(trim($raw));

        return in_array($t, self::KNOWN_TYPES, true) ? $t : 'message';
    }
}
