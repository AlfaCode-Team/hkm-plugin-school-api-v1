<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Application\Services;

use Plugins\SchoolApiV1\Application\Contracts\AdminRecords;
use Plugins\SchoolApiV1\Application\Contracts\SchoolRecords;
use Plugins\SchoolApiV1\Application\Support\LegacyCall;
use Plugins\SchoolApiV1\Application\Support\LegacyReply;
use Plugins\SchoolApiV1\Domain\Notify\AdminPrefs;

/**
 * The school-admin app: dashboard, device registration, calendar, notifications,
 * notification preferences and the weekly presence chart.
 *
 * Mirrors `api/admin/*.php`, which all include `admin/_admin.php`. Every one of
 * them calls `admin_school()` (api/admin/_admin.php:18-27): a valid token whose role is
 * `admin`, whose sub is the school id. Anything else is 403 `forbidden`.
 *
 * The ORDER of method check and auth differs per file, and the port keeps each
 * file's own order: dashboard, device, presence_week check the method first;
 * events, notifications and prefs authenticate first.
 */
final class AdminService
{
    /** @var list<string> api/admin/events.php:20 */
    private const AUDIENCES = ['tous', 'admin', 'enseignants', 'parents', 'eleves'];

    /** @var list<string> api/admin/events.php:21 */
    private const CATEGORIES = ['general', 'examen', 'reunion', 'activite', 'jour_ferie', 'autre'];

    public function __construct(
        private readonly LegacyGuard $guard,
        private readonly SchoolRecords $school,
        private readonly AdminRecords $admin,
    ) {}

    /** api/admin/dashboard.php */
    public function dashboard(LegacyCall $call): LegacyReply
    {
        if (!$call->isMethod('GET')) {
            return LegacyReply::error(405, 'Méthode non autorisée.', 'method_not_allowed');
        }
        $sid = $this->adminSchool($call);
        if ($sid instanceof LegacyReply) {
            return $sid;
        }

        try {
            $info  = $this->school->schoolRow($sid) ?? [];
            $cards = $this->school->dashboardCounts($sid);
            $rate  = $this->school->exchangeRate($sid);
            $logo  = (string) ($info['school_logo'] ?? '');

            return LegacyReply::json([
                'school' => [
                    'id'         => $sid,
                    'name'       => (string) ($info['school_name'] ?? ''),
                    'type'       => (string) ($info['school_type'] ?? ''),
                    'level'      => (string) ($info['school_level'] ?? ''),
                    'email'      => (string) ($info['school_email'] ?? ''),
                    'phone'      => (string) ($info['school_phone'] ?? ''),
                    'city'       => (string) ($info['city'] ?? ''),
                    'country'    => (string) ($info['country'] ?? ''),
                    'owner'      => (string) ($info['owner_fullname'] ?? ''),
                    'admin'      => (string) ($info['admin_fullname'] ?? ''),
                    'adminEmail' => (string) ($info['admin_email'] ?? ''),
                    'status'     => (string) ($info['status'] ?? ''),
                    'since'      => (string) ($info['created_at_iso'] ?? ''),
                    'logo'       => $logo !== '' ? $call->assetUrl('uploads/logo/Mini/' . $logo) : null,
                    'logoFull'   => $logo !== '' ? $call->assetUrl('uploads/logo/' . $logo) : null,
                ],
                'cards' => [
                    'students'  => (int) $cards['students'],
                    'teachers'  => (int) $cards['teachers'],
                    'staff'     => (int) $cards['staff'],
                    'parents'   => (int) $cards['parents'],
                    'documents' => (int) $cards['documents'],
                    'classes'   => (int) $cards['classes'],
                ],
                'rate' => $rate === null ? null : [
                    'date'   => (string) $rate['jour'],
                    'set'    => (bool) $rate['defini'],
                    'CDF'    => (float) $rate['rates']['CDF'],
                    'UGX'    => (float) $rate['rates']['UGX'],
                    'setBy'  => (string) ($rate['par'] ?? ''),
                    'source' => (string) ($rate['source'] ?? ''),
                ],
                'unseen'          => $this->admin->unseenCount($sid),
                'pendingExpenses' => (int) $cards['pendingExpenses'],
            ]);
        } catch (\Throwable) {
            return AuthService::internal();
        }
    }

    /** api/admin/device.php — POST { token, platform } or { token, action: "unregister" }. */
    public function device(LegacyCall $call): LegacyReply
    {
        if (!$call->isMethod('POST')) {
            return LegacyReply::error(405, 'Méthode non autorisée.', 'method_not_allowed');
        }
        $sid = $this->adminSchool($call);
        if ($sid instanceof LegacyReply) {
            return $sid;
        }

        $token    = trim(LegacyCall::str($call->body('token') ?? ''));
        $platform = strtolower(LegacyCall::str($call->body('platform') ?? 'android')) === 'ios' ? 'ios' : 'android';
        if ($token === '' || strlen($token) > 255) {
            return LegacyReply::error(400, 'Jeton d’appareil manquant.', 'missing_token');
        }

        try {
            if (($call->body('action') ?? '') === 'unregister') {
                $this->admin->unregisterDevice($sid, $token);
            } else {
                $this->admin->registerDevice($sid, $token, $platform);
            }
        } catch (\Throwable) {
            return AuthService::internal();
        }

        return LegacyReply::json(['success' => true]);
    }

    /** api/admin/events.php — GET ?action=month|upcoming, POST ?action=create|update|delete. */
    public function events(LegacyCall $call): LegacyReply
    {
        $sid = $this->adminSchool($call);
        if ($sid instanceof LegacyReply) {
            return $sid;
        }

        $action = LegacyCall::str($call->get('action') ?? '');

        try {
            if ($call->isMethod('GET') && $action === 'month') {
                $year  = (int) ($call->get('year') ?? 0);
                $month = (int) ($call->get('month') ?? 0);
                if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
                    return LegacyReply::error(400, 'Paramètres du mois invalides.', 'invalid');
                }
                $start = sprintf('%04d-%02d-01', $year, $month);
                $end   = (new \DateTimeImmutable($start))->format('Y-m-t');

                return LegacyReply::json([
                    'ok'     => true,
                    'events' => $this->admin->eventsBetween($sid, $start, $end),
                ]);
            }

            if ($call->isMethod('GET') && $action === 'upcoming') {
                $limit = max(1, min(20, (int) ($call->get('limit') ?? 5)));
                $today = (new \DateTimeImmutable('now', new \DateTimeZone('Africa/Kampala')))->format('Y-m-d');

                return LegacyReply::json([
                    'ok'     => true,
                    'events' => $this->admin->upcomingEvents($sid, $today, $limit),
                ]);
            }

            if (!$call->isMethod('POST')) {
                return LegacyReply::error(400, 'Action inconnue.', 'unknown_action');
            }

            $id = (int) ($call->get('id') ?? 0);

            if ($action === 'create') {
                $fields = self::eventFields($call);
                if ($fields instanceof LegacyReply) {
                    return $fields;
                }
                $newId = $this->admin->createEvent($sid, $fields);

                return LegacyReply::json(['ok' => true, 'message' => 'Événement ajouté.', 'id' => $newId]);
            }

            if ($action === 'update') {
                if ($id <= 0) {
                    return LegacyReply::error(400, 'ID invalide.', 'invalid');
                }
                $fields = self::eventFields($call);
                if ($fields instanceof LegacyReply) {
                    return $fields;
                }
                if (!$this->admin->updateEvent($sid, $id, $fields)) {
                    return LegacyReply::error(404, 'Événement introuvable.', 'not_found');
                }

                return LegacyReply::json(['ok' => true, 'message' => 'Événement modifié.']);
            }

            if ($action === 'delete') {
                if ($id <= 0) {
                    return LegacyReply::error(400, 'ID invalide.', 'invalid');
                }
                if (!$this->admin->deleteEvent($sid, $id)) {
                    return LegacyReply::error(404, 'Événement introuvable.', 'not_found');
                }

                return LegacyReply::json(['ok' => true, 'message' => 'Événement supprimé.']);
            }

            return LegacyReply::error(400, 'Action inconnue.', 'unknown_action');
        } catch (\Throwable) {
            return AuthService::internal();
        }
    }

    /** api/admin/notifications.php — GET the history, POST { action: seen | seen_all }. */
    public function notifications(LegacyCall $call): LegacyReply
    {
        $sid = $this->adminSchool($call);
        if ($sid instanceof LegacyReply) {
            return $sid;
        }

        try {
            if ($call->isMethod('POST')) {
                $action = LegacyCall::str($call->body('action') ?? '');
                if ($action === 'seen_all') {
                    $this->admin->markNotificationsSeen($sid, null);
                } elseif ($action === 'seen') {
                    $ids = array_values(array_filter(
                        array_map('intval', self::castArray($call->body('ids'))),
                        static fn (int $i): bool => $i > 0,
                    ));
                    if ($ids !== []) {
                        $this->admin->markNotificationsSeen($sid, $ids);
                    }
                } else {
                    return LegacyReply::error(400, 'Action inconnue.', 'bad_action');
                }

                return LegacyReply::json(['success' => true]);
            }

            $page     = max(1, (int) ($call->get('page') ?? 1));
            $pageSize = max(1, min(50, (int) ($call->get('pageSize') ?? 10)));
            $cat      = LegacyCall::str($call->get('category') ?? '');
            $category = ($cat !== '' && isset(AdminPrefs::CATEGORIES[$cat])) ? $cat : null;

            $listed   = $this->admin->notifications($sid, $page, $pageSize, $category);
            $items    = array_map(static fn (array $r): array => [
                'id'         => (string) $r['id'],
                'category'   => (string) $r['category'],
                'title'      => (string) $r['title'],
                'body'       => (string) ($r['body'] ?? ''),
                'data'       => self::decodeData($r['data'] ?? null),
                'is_seen'    => (bool) (int) ($r['is_seen'] ?? 0),
                'created_at' => !empty($r['created_ts']) ? gmdate('c', (int) $r['created_ts']) : '',
            ], $listed['rows']);

            return LegacyReply::json([
                'items'    => $items,
                'page'     => $page,
                'pageSize' => $pageSize,
                'total'    => (int) $listed['total'],
                'unseen'   => (int) $listed['unseen'],
            ]);
        } catch (\Throwable) {
            return AuthService::internal();
        }
    }

    /** api/admin/prefs.php — GET ?token=…, POST { token, muted, silent, sound }. */
    public function prefs(LegacyCall $call): LegacyReply
    {
        $sid = $this->adminSchool($call);
        if ($sid instanceof LegacyReply) {
            return $sid;
        }

        $categories = [];
        foreach (AdminPrefs::CATEGORIES as $key => $label) {
            $categories[] = ['key' => $key, 'label' => $label];
        }

        try {
            if ($call->isMethod('POST')) {
                $token = trim(LegacyCall::str($call->body('token') ?? ''));
                if ($token === '') {
                    return LegacyReply::error(400, 'Jeton d’appareil manquant.', 'missing_token');
                }
                $prefs    = AdminPrefs::fromBody($call->body('muted'), $call->body('silent'), $call->body('sound'));
                $platform = strtolower(LegacyCall::str($call->body('platform') ?? '')) === 'ios' ? 'ios' : 'android';
                $this->admin->saveDevicePrefs($sid, $token, $platform, (string) json_encode($prefs));

                return LegacyReply::json(['success' => true, 'prefs' => $prefs]);
            }

            $token = trim(LegacyCall::str($call->get('token') ?? ''));
            $raw   = $token !== '' ? $this->admin->devicePrefs($sid, $token) : null;

            return LegacyReply::json([
                'categories' => $categories,
                'prefs'      => AdminPrefs::decode($raw),
            ]);
        } catch (\Throwable) {
            return AuthService::internal();
        }
    }

    /** api/admin/presence_week.php — GET ?week=0 (0 this week, down to -52). */
    public function presenceWeek(LegacyCall $call): LegacyReply
    {
        if (!$call->isMethod('GET')) {
            return LegacyReply::error(405, 'Méthode non autorisée.', 'method_not_allowed');
        }
        $sid = $this->adminSchool($call);
        if ($sid instanceof LegacyReply) {
            return $sid;
        }

        $offset = max(-52, min(0, (int) ($call->get('week') ?? 0)));

        try {
            $tz     = new \DateTimeZone('Africa/Kampala');
            $monday = (new \DateTimeImmutable('monday this week', $tz))->modify(($offset * 7) . ' days');

            $dates = [];
            for ($i = 0; $i < 7; $i++) {
                $dates[] = $monday->modify("+{$i} days")->format('Y-m-d');
            }
            $todayStr = (new \DateTimeImmutable('now', $tz))->format('Y-m-d');

            $counted = $this->school->presenceCounts($sid, $dates[0], $dates[6]);
            $total   = (int) $counted['total'];

            $present = [];
            $late    = [];
            foreach ($dates as $d) {
                $present[$d] = (int) ($counted['days'][$d]['present'] ?? 0);
                $late[$d]    = (int) ($counted['days'][$d]['late'] ?? 0);
            }

            $labels = ['L', 'M', 'M', 'J', 'V', 'S', 'D'];
            $pct    = static fn (int $n): int => $total > 0 ? (int) round($n / $total * 100) : 0;

            $days = [];
            foreach ($dates as $i => $d) {
                $days[] = [
                    'date'       => $d,
                    'label'      => $labels[$i],
                    'present'    => $present[$d],
                    'late'       => $late[$d],
                    'presentPct' => $pct($present[$d]),
                    'latePct'    => $pct($late[$d]),
                    'onTimePct'  => $pct($present[$d]) - $pct($late[$d]),
                    'future'     => $d > $todayStr,
                ];
            }

            $today = null;
            if (array_key_exists($todayStr, $present)) {
                $today = [
                    'date'    => $todayStr,
                    'present' => $present[$todayStr],
                    'late'    => $late[$todayStr],
                    'absent'  => max(0, $total - $present[$todayStr]),
                    'pct'     => $pct($present[$todayStr]),
                ];
            }

            return LegacyReply::json([
                'week'  => ['offset' => $offset, 'start' => $dates[0], 'end' => $dates[6]],
                'total' => $total,
                'days'  => $days,
                'today' => $today,
            ]);
        } catch (\Throwable) {
            return AuthService::internal();
        }
    }

    /**
     * `admin_school()`, api/admin/_admin.php:18-27. Returns the school id, or the reply.
     */
    private function adminSchool(LegacyCall $call): string|LegacyReply
    {
        $auth = $this->guard->requireAuth($call);
        if ($auth instanceof LegacyReply) {
            return $auth;
        }

        $role = strtolower((string) ($auth['role'] ?? ''));
        $sid  = (string) ($auth['sub'] ?? '');
        if ($role !== 'admin' || $sid === '') {
            return LegacyReply::error(403, 'Réservé à l’administration de l’école.', 'forbidden');
        }

        return $sid;
    }

    /**
     * api/admin/events.php:27-49 `event_fields()`. The order of its checks is the legacy's:
     * title and start date first, then the end-before-start rule.
     *
     * @return array<string, string>|LegacyReply
     */
    private static function eventFields(LegacyCall $call): array|LegacyReply
    {
        $date = static fn (mixed $v): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', LegacyCall::str($v)) === 1 ? LegacyCall::str($v) : '';
        $time = static fn (mixed $v): string => preg_match('/^\d{2}:\d{2}(:\d{2})?$/', LegacyCall::str($v)) === 1 ? LegacyCall::str($v) : '';

        $b = $call->json;

        $fields = [
            'title'       => mb_substr(trim(LegacyCall::str($b['title'] ?? '')), 0, 190),
            'description' => trim(LegacyCall::str($b['description'] ?? '')),
            'start_date'  => $date($b['start_date'] ?? ''),
            'start_time'  => $time($b['start_time'] ?? ''),
            'end_date'    => $date($b['end_date'] ?? ''),
            'end_time'    => $time($b['end_time'] ?? ''),
            'location'    => mb_substr(trim(LegacyCall::str($b['location'] ?? '')), 0, 190),
            'audience'    => in_array($b['audience'] ?? '', self::AUDIENCES, true) ? (string) $b['audience'] : 'tous',
            'category'    => in_array($b['category'] ?? '', self::CATEGORIES, true) ? (string) $b['category'] : 'general',
        ];

        if ($fields['title'] === '' || $fields['start_date'] === '') {
            return LegacyReply::error(400, 'Veuillez saisir au minimum la date et le titre.', 'invalid');
        }
        if ($fields['end_date'] !== '' && $fields['end_date'] < $fields['start_date']) {
            return LegacyReply::error(400, 'La date de fin précède la date de début.', 'invalid');
        }

        return $fields;
    }

    /** @return list<mixed> PHP's (array) cast, as the legacy applies it to `ids`. */
    private static function castArray(mixed $value): array
    {
        if (is_array($value)) {
            return array_values($value);
        }

        return $value === null ? [] : [$value];
    }

    /** api/admin/notifications.php:64 — the stored JSON, or an empty object. */
    private static function decodeData(mixed $raw): array|object
    {
        if (!is_string($raw) || $raw === '') {
            return new \stdClass();
        }
        $decoded = json_decode($raw, true);

        return $decoded ? $decoded : new \stdClass();
    }
}
