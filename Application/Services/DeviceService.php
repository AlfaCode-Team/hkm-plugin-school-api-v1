<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Application\Services;

use Plugins\SchoolApiV1\Application\Contracts\DeviceRecords;
use Plugins\SchoolApiV1\Application\Contracts\SchoolRecords;
use Plugins\SchoolApiV1\Application\Contracts\StockSignatures;
use Plugins\SchoolApiV1\Application\Support\LegacyCall;
use Plugins\SchoolApiV1\Application\Support\LegacyReply;
use Plugins\SchoolApiV1\Application\Support\LegacyRefusal;
use Plugins\SchoolApiV1\Application\Contracts\ScanIntake;
use Plugins\SchoolApiV1\Domain\Access\DeviceReadAccess;
use Plugins\SchoolApiV1\Domain\Stock\SignatureVerdict;

/**
 * The endpoints that carry NO authentication in the legacy, and that the desktop
 * gateway and the school PCs call: scans, enrolment, arrival times, sync
 * bookkeeping, stock signatures, and the open class and student listings.
 *
 * THESE ARE THE ENDPOINTS THE SECURITY REVIEW IS ABOUT. Each one is listed, with
 * its citation, in PORT.md §3. The legacy answers them with no check at all; the
 * port keeps that as the default (`SCHOOL_API_V1_OPEN_ENDPOINTS=allow`), and
 * {@see LegacyGuard::openEndpoint()} is where a deployment tightens them.
 *
 * Mirrors: api/save_arrival.php, save_attendance.php, save_fingerprint.php,
 * save_user.php, update_sync_status.php, stock_signature_pending.php,
 * stock_signature_confirm.php, get_classes.php, get_students.php, and the four
 * actions of api/api.php.
 *
 * Failure rule for every write here: a write that did not happen is never
 * reported as one that did. The device keeps its copy and retries, which is the
 * legacy's own contract with the gateway's SQLite queue.
 */
final class DeviceService
{
    /** api/save_attendance.php:29-40 — the timestamp format the legacy validates. */
    private const TIMESTAMP = '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/';

    public function __construct(
        private readonly LegacyGuard $guard,
        private readonly DeviceRecords $device,
        private readonly SchoolRecords $school,
        private readonly StockSignatures $stock,
        private readonly ScanIntake $scans,
    ) {}

    /** save_arrival.php — JSON { school_id, type, id, arrival_time|time, departure_time }. Any method. */
    public function saveArrival(LegacyCall $call): LegacyReply
    {
        $denied = $this->guard->openEndpoint($call, false);
        if ($denied !== null) {
            return $denied;
        }

        $data = $call->json;

        $schoolId    = $data['school_id'] ?? '';
        $type        = $data['type'] ?? '';
        $referenceId = $data['id'] ?? '';
        $arrival     = $data['arrival_time'] ?? ($data['time'] ?? null);
        $departure   = $data['departure_time'] ?? null;

        if (LegacyCall::empty($schoolId) || LegacyCall::empty($type) || LegacyCall::empty($referenceId)) {
            return LegacyReply::json(['status' => 'error', 'message' => 'Paramètres manquants.']);
        }

        // api/save_arrival.php:20-72: the three branches write different columns.
        $arr = LegacyCall::empty($arrival) ? null : LegacyCall::str($arrival);
        $dep = LegacyCall::empty($departure) ? null : LegacyCall::str($departure);
        if ($arr === null && $dep === null) {
            return LegacyReply::json(['status' => 'error', 'message' => 'Aucune heure fournie.']);
        }

        try {
            $row = $this->device->saveArrivalTimes(
                LegacyCall::str($schoolId),
                LegacyCall::str($type),
                LegacyCall::str($referenceId),
                $arr,
                $dep,
            );
        } catch (\Throwable) {
            return LegacyReply::json(['status' => 'error', 'message' => 'Erreur interne du serveur.']);
        }

        return LegacyReply::json([
            'status'         => 'success',
            'arrival_time'   => $row['arrival_time'] ?? $arr,
            'departure_time' => $row['departure_time'] ?? $dep,
            'last_modified'  => $row['last_modified'] ?? date('Y-m-d H:i:s'),
        ]);
    }

    /** save_attendance.php — form fields user_id, school_id, machine_ip, timestamp. Any method. */
    public function saveAttendance(LegacyCall $call): LegacyReply
    {
        $denied = $this->guard->openEndpoint($call, false);
        if ($denied !== null) {
            return $denied;
        }

        $userId    = $call->post('user_id') ?? '';
        $schoolId  = $call->post('school_id') ?? '';
        $machineIp = $call->post('machine_ip') ?? '';
        $timestamp = $call->post('timestamp') ?? '';

        if (LegacyCall::empty($userId) || LegacyCall::empty($schoolId)
            || LegacyCall::empty($machineIp) || LegacyCall::empty($timestamp)) {
            return LegacyReply::json(['status' => 'error', 'message' => 'Missing required fields'], 400);
        }

        $timestamp = LegacyCall::str($timestamp);
        if (preg_match(self::TIMESTAMP, $timestamp) !== 1) {
            return LegacyReply::json(['status' => 'error', 'message' => 'Invalid timestamp format'], 400);
        }

        // The school_id is accepted and IGNORED: one school per database, and
        // clients still send it. It is required (above) because the legacy did.
        try {
            $receipt = $this->scans->record(LegacyCall::str($userId), $timestamp, LegacyCall::str($machineIp));
        } catch (LegacyRefusal $e) {
            return LegacyReply::json(['status' => 'error', 'message' => $e->getMessage()], 400);
        } catch (\Throwable) {
            return LegacyReply::json(['status' => 'error', 'message' => 'Erreur interne du serveur.'], 500);
        }

        // api/save_attendance.php:238 — accepted. :247 — refused, with `inserted: false`.
        // A refusal is still a 200: the device must drop it from its queue.
        if ($receipt['accepted']) {
            return LegacyReply::json([
                'status'          => 'success',
                'message'         => $receipt['message'],
                'linked_recorded' => $receipt['linked_recorded'],
            ]);
        }

        return LegacyReply::json([
            'status'          => 'success',
            'message'         => $receipt['message'],
            'inserted'        => false,
            'linked_recorded' => $receipt['linked_recorded'],
        ]);
    }

    /**
     * save_fingerprint.php — JSON { userid, template }. Any method.
     *
     * ALWAYS A BEARER REQUEST, whatever `SCHOOL_API_V1_OPEN_ENDPOINTS` says,
     * and the switch is the reason this needed saying.
     *
     * `openEndpoint()`'s second argument asks whether the endpoint ANSWERS
     * with personal or biometric data, so this one passed `false` truthfully:
     * it returns a status and nothing else. But the `reads` level was built
     * around DISCLOSURE, and that is the wrong axis for this endpoint. This is
     * a biometric WRITE: it takes a `userid` and a `template` from the request
     * body and overwrites `users.fingerprint_template` for that user
     * (legacy: api/save_fingerprint.php:27). The legacy has no session, no
     * token and no check of any kind in its 39 lines.
     *
     * So the open default let anyone who could reach the URL replace any
     * person's enrolled fingerprint with one of their own choosing. That is
     * not an enrolment hole, it is biometric credential takeover, and it is
     * the one kind of credential that CANNOT BE REISSUED — the person cannot
     * be given a new thumb. Reading a template is the finding this module
     * already treats as its most serious; overwriting one is worse.
     *
     * Admitted: an `admin` or `receptionist` token. Enrolment happens at the
     * desk, which is who those roles are. There is no school id in the payload
     * to bind `sub` against — the legacy keys only on `userid` — so this is a
     * role check and the binding gap is recorded in PORT.md §3.2 rather than
     * papered over.
     */
    public function saveFingerprint(LegacyCall $call): LegacyReply
    {
        $auth = $this->guard->requireAuth($call);
        if ($auth instanceof LegacyReply) {
            return $auth;
        }

        if (!in_array(
            strtolower(trim((string) ($auth['role'] ?? ''))),
            ['admin', 'receptionist'],
            true,
        )) {
            return LegacyReply::error(403, 'Réservé à l’administration de l’école.', 'forbidden');
        }

        $userid   = $call->body('userid');
        $template = $call->body('template');

        if ($userid === null || $template === null) {
            return LegacyReply::json(['success' => false, 'message' => 'Missing userid or template data.']);
        }

        try {
            $this->device->saveFingerprint(LegacyCall::str($userid), LegacyCall::str($template));
        } catch (\Throwable) {
            return LegacyReply::json(['success' => false, 'message' => 'Erreur interne du serveur.']);
        }

        return LegacyReply::json(['success' => true, 'message' => 'Template saved successfully']);
    }

    /** save_user.php — form fields user_id, school_id, classroom, left_thumb, right_thumb. POST only. */
    /**
     * save_user.php — the other biometric WRITE, and the more exposed of the two.
     *
     * ALWAYS A BEARER REQUEST, for the same reason as
     * {@see saveFingerprint()}: it writes `left_thumb` and `right_thumb` from
     * the request body (legacy: api/save_user.php:16-17) and the legacy has no
     * authentication in its 50 lines.
     *
     * What makes this one worse is its first line:
     * `Access-Control-Allow-Origin: *` (legacy: api/save_user.php:2). The
     * legacy deliberately invites CROSS-ORIGIN posts, so any page in any
     * browser could enrol thumbs against any user in any school — the
     * `school_id` is taken from the body too.
     *
     * This endpoint DOES carry a school id, so unlike `saveFingerprint()` it
     * is bound: an admin or receptionist token whose `sub` is the school being
     * written to. A valid token for school A cannot enrol into school B.
     */
    public function saveUser(LegacyCall $call): LegacyReply
    {
        $auth = $this->guard->requireAuth($call);
        if ($auth instanceof LegacyReply) {
            return $auth;
        }
        if (!$call->isMethod('POST')) {
            // The legacy prints nothing for any other method.
            return LegacyReply::silent();
        }

        $userId  = $call->post('user_id') ?? '';
        $schoolId = $call->post('school_id') ?? '';
        if (LegacyCall::empty($userId) || LegacyCall::empty($schoolId)) {
            return LegacyReply::json(['status' => 'error', 'message' => 'Missing required IDs.']);
        }

        if (DeviceReadAccess::forStaff(
            (string) ($auth['role'] ?? ''),
            (string) ($auth['sub'] ?? ''),
            LegacyCall::str($schoolId),
            ['admin', 'receptionist'],
        ) === DeviceReadAccess::DENIED) {
            return LegacyReply::error(403, 'Réservé à l’administration de l’école.', 'forbidden');
        }

        try {
            $this->device->saveEnrolment(
                LegacyCall::str($userId),
                LegacyCall::str($schoolId),
                LegacyCall::str($call->post('classroom') ?? ''),
                LegacyCall::str($call->post('left_thumb') ?? ''),
                LegacyCall::str($call->post('right_thumb') ?? ''),
            );
        } catch (\Throwable) {
            return LegacyReply::json(['status' => 'error', 'message' => 'Erreur interne du serveur.']);
        }

        return LegacyReply::json(['status' => 'success', 'message' => 'Données biométriques enregistrées !']);
    }

    /** update_sync_status.php — form fields school_id, machine_ip, userids (comma-separated). POST only. */
    public function updateSyncStatus(LegacyCall $call): LegacyReply
    {
        $denied = $this->guard->openEndpoint($call, false);
        if ($denied !== null) {
            return $denied;
        }
        if (!$call->isMethod('POST')) {
            return LegacyReply::silent();
        }

        $schoolId  = $call->post('school_id') ?? '';
        $machineIp = $call->post('machine_ip') ?? '';
        $userids   = $call->post('userids') ?? '';

        if (LegacyCall::empty($schoolId) || LegacyCall::empty($machineIp) || LegacyCall::empty($userids)) {
            return LegacyReply::json(['status' => 'error', 'message' => 'Données manquantes.']);
        }

        try {
            $updated = $this->device->markSynced(
                LegacyCall::str($schoolId),
                LegacyCall::str($machineIp),
                explode(',', LegacyCall::str($userids)),
            );
        } catch (\Throwable) {
            return LegacyReply::json(['status' => 'error', 'message' => 'Erreur interne du serveur.']);
        }

        return LegacyReply::json(['status' => 'success', 'updated' => $updated]);
    }

    /**
     * stock_signature_pending.php — the gateway's poll. school_id via $_REQUEST.
     *
     * Answers the enrolled fingerprint TEMPLATES of the school. It is therefore
     * ALWAYS a bearer request, whatever SCHOOL_API_V1_OPEN_ENDPOINTS says: the
     * legacy's only gate is the school id, which is not a secret
     * (api/stock_signature_pending.php:43-48). Admitted: an admin token whose sub is
     * the school asked for (PORT.md §3.2). Answers 401 without a token and 403
     * for any other caller. Neither answer carries template data.
     */
    public function stockPending(LegacyCall $call): LegacyReply
    {
        $auth = $this->guard->requireAuth($call);
        if ($auth instanceof LegacyReply) {
            return $auth;
        }

        $schoolId = trim(LegacyCall::str($call->request('school_id') ?? ''));
        if ($schoolId === '') {
            return LegacyReply::json(['pending' => false, 'error' => 'school_id manquant'], 400);
        }

        if (DeviceReadAccess::forStaff(
            (string) ($auth['role'] ?? ''),
            (string) ($auth['sub'] ?? ''),
            $schoolId,
            ['admin'],
        ) === DeviceReadAccess::DENIED) {
            return LegacyReply::error(403, 'Réservé à l’administration de l’école.', 'forbidden');
        }

        try {
            $next = $this->stock->nextPending($schoolId);
        } catch (\Throwable) {
            return LegacyReply::json(['pending' => false, 'error' => 'server_error'], 500);
        }

        return LegacyReply::json($next === null ? ['pending' => false] : ['pending' => true] + $next);
    }

    /** stock_signature_confirm.php — the gateway's verdict. Everything via $_REQUEST. */
    public function stockConfirm(LegacyCall $call): LegacyReply
    {
        $denied = $this->guard->openEndpoint($call, false);
        if ($denied !== null) {
            return $denied;
        }

        $schoolId = trim(LegacyCall::str($call->request('school_id') ?? ''));
        $sigId    = trim(LegacyCall::str($call->request('signature_id') ?? ''));
        if ($schoolId === '' || $sigId === '') {
            return LegacyReply::json(['status' => 'error', 'message' => 'school_id ou signature_id manquant'], 400);
        }

        $matched   = in_array(LegacyCall::str($call->request('matched') ?? '0'), ['1', 'true', 'yes'], true);
        $score     = max(0, min(100, (int) ($call->request('score') ?? 0)));
        $template  = LegacyCall::str($call->request('template') ?? '');
        $machine   = mb_substr(LegacyCall::str($call->request('machine_ip') ?? ''), 0, 64);
        $reason    = mb_substr(LegacyCall::str($call->request('reason') ?? ''), 0, 255);
        $matchedId = trim(LegacyCall::str($call->request('matched_user_id') ?? ''));
        $candRaw   = LegacyCall::str($call->request('candidates') ?? '');

        // The template is evidence, not a credential: capped, as the legacy caps it.
        if (strlen($template) > 65000) {
            $template = substr($template, 0, 65000);
        }

        // "Runners-up" are kept only if they parse, and only the top five.
        $candidates = null;
        if ($candRaw !== '') {
            $c = json_decode($candRaw, true);
            if (is_array($c)) {
                $candidates = json_encode(array_slice($c, 0, 5), JSON_UNESCAPED_UNICODE);
            }
        }

        try {
            $req = $this->stock->signatureRequest($schoolId, $sigId);
            if ($req === null) {
                return LegacyReply::json(['status' => 'error', 'message' => 'Demande introuvable.'], 404);
            }

            $mode      = (string) ($req['mode'] ?? 'verify');
            $threshold = max(1, min(100, (int) ($req['threshold'] ?? 60)));

            $student = null;
            if ($matched && $mode === SignatureVerdict::MODE_IDENTIFY && $matchedId !== '') {
                $student = $this->stock->activeStudent($schoolId, $matchedId);
            }

            $decision = SignatureVerdict::decide(
                $matched,
                $score,
                $threshold,
                $mode,
                $matchedId,
                $matchedId !== '' && $matched && $mode === SignatureVerdict::MODE_IDENTIFY ? $student !== null : null,
                $reason,
            );
            $matched = $decision['matched'];
            $reason  = $decision['reason'];

            $stu = $matched ? $student : null;

            $changed = $this->stock->recordVerdict($schoolId, $sigId, [
                'status'          => $matched ? 'signed' : 'failed',
                'score'           => $score,
                'template'        => $template !== '' ? $template : null,
                'matched_user_id' => $matched ? $matchedId : '',
                'student_id'      => $stu['student_uniqid'] ?? '',
                'student_name'    => $stu['full_name'] ?? '',
                'student_class'   => $stu['class'] ?? '',
                'candidates'      => $candidates,
                'device_ip'       => $machine,
                'failure_reason'  => $decision['reason'],
                'mode'            => $mode,
            ]);
        } catch (\Throwable) {
            return LegacyReply::json(['status' => 'error', 'message' => 'server_error'], 500);
        }

        if ($changed < 1) {
            // Not an error the gateway should retry: the request was already
            // resolved, cancelled or expired. Dropping it is the right answer.
            return LegacyReply::json([
                'status'  => 'ignored',
                'message' => 'Demande déjà traitée, annulée ou expirée.',
            ], 409);
        }

        return LegacyReply::json([
            'status'  => 'success',
            'signed'  => $matched,
            'score'   => $score,
            'student' => $matched && $stu !== null
                ? ['id' => (string) $stu['student_uniqid'], 'name' => (string) $stu['full_name'], 'class' => (string) $stu['class']]
                : null,
            'message' => $matched ? 'Signature enregistrée.' : 'Échec de vérification enregistré.',
        ]);
    }

    /** get_classes.php — ?school_id=. Open. The class list with its arrival and departure times. */
    public function classesWithTimes(LegacyCall $call): LegacyReply
    {
        $denied = $this->guard->openEndpoint($call, false);
        if ($denied !== null) {
            return $denied;
        }

        $schoolId = LegacyCall::str($call->get('school_id') ?? '');
        if (LegacyCall::empty($schoolId)) {
            return LegacyReply::json(['status' => 'error', 'message' => 'Missing school_id']);
        }

        try {
            $classes = $this->school->classesWithTimes($schoolId);
        } catch (\Throwable) {
            return LegacyReply::json(['status' => 'error', 'message' => 'Erreur interne du serveur.']);
        }

        if ($classes === []) {
            return LegacyReply::json([
                'status'  => 'empty',
                'message' => 'Aucune classe trouvée pour cette école.',
                'classes' => [],
            ]);
        }

        return LegacyReply::json(['status' => 'success', 'classes' => $classes]);
    }

    /**
     * get_students.php — ?lst_timestamp=. Open, and NOT scoped to a school: the
     * legacy checks that school_id is present and then reads the day's attendance
     * log for the whole database (PORT.md §4).
     */
    public function scanLog(LegacyCall $call): LegacyReply
    {
        // ALWAYS a bearer request, whatever SCHOOL_API_V1_OPEN_ENDPOINTS says: the
        // answer is every child's attendance row for the day, across the database
        // (api/get_students.php:31-47 has no school predicate), so an anonymous caller
        // reads the whole attendance log. PORT.md §3.2.
        $auth = $this->guard->requireAuth($call);
        if ($auth instanceof LegacyReply) {
            return $auth;
        }

        $schoolId = LegacyCall::str($call->get('school_id') ?? '');
        if (LegacyCall::empty($schoolId)) {
            return LegacyReply::json(['status' => 'error', 'message' => 'Missing school_id']);
        }

        if (DeviceReadAccess::forStaff(
            (string) ($auth['role'] ?? ''),
            (string) ($auth['sub'] ?? ''),
            $schoolId,
            ['admin', 'receptionist'],
        ) === DeviceReadAccess::DENIED) {
            return LegacyReply::error(403, 'Réservé à l’administration de l’école.', 'forbidden');
        }

        $since = $call->get('lst_timestamp');
        $since = $since === null ? '1970-01-01 00:00:00' : LegacyCall::str($since);

        try {
            $rows = $this->device->scanLogsSince($since, date('Y-m-d'));
        } catch (\Throwable) {
            return LegacyReply::json(['status' => 'error', 'message' => 'Erreur interne du serveur.']);
        }

        $data = array_map(static fn (array $r): array => [
            'log_id'    => $r['log_id'] ?? null,
            'user_id'   => (string) ($r['user_id'] ?? ''),
            'status'    => (string) ($r['status'] ?? ''),
            'timestamp' => (string) ($r['timestamp'] ?? ''),
            'time_only' => (string) ($r['time_only'] ?? ''),
            'verify'    => (bool) ($r['verify'] ?? false),
        ], $rows);

        return LegacyReply::json(['status' => 'success', 'data' => $data]);
    }

    /**
     * The bearer, school-bound admin gate for a read that answers fingerprint
     * templates. Null means admitted. It is NOT governed by
     * SCHOOL_API_V1_OPEN_ENDPOINTS: the switch can only tighten what it governs,
     * and a template read is never anonymous (PORT.md section 3.2).
     */
    private function schoolAdminOnly(LegacyCall $call, string $schoolId): ?LegacyReply
    {
        $auth = $this->guard->requireAuth($call);
        if ($auth instanceof LegacyReply) {
            return $auth;
        }

        if (DeviceReadAccess::forStaff(
            (string) ($auth['role'] ?? ''),
            (string) ($auth['sub'] ?? ''),
            $schoolId,
            ['admin'],
        ) === DeviceReadAccess::DENIED) {
            return LegacyReply::error(403, 'Réservé à l’administration de l’école.', 'forbidden');
        }

        return null;
    }

    /**
     * api/api.php — one URL, four actions, selected by `?action=` (or a POST
     * `action` when there is no query one). It has no method check at all.
     */
    public function dispatch(LegacyCall $call): LegacyReply
    {
        $action = LegacyCall::str($call->query['action'] ?? $call->form['action'] ?? '');

        return match ($action) {
            'get_classes'       => $this->apiClasses($call),
            'get_students'      => $this->apiStudents($call),
            'mark_synced'       => $this->apiMarkSynced($call),
            'get_teachers_staff' => $this->apiStaff($call),
            default             => LegacyReply::json(['error' => 'Invalid action']),
        };
    }

    /** api/api.php:15-25 — `SELECT DISTINCT class AS classroom`, fetched with FETCH_BOTH. */
    private function apiClasses(LegacyCall $call): LegacyReply
    {
        $denied = $this->guard->openEndpoint($call, false);
        if ($denied !== null) {
            return $denied;
        }

        try {
            $names = $this->device->classNames(LegacyCall::str($call->get('school_id') ?? ''));
        } catch (\Throwable) {
            return LegacyReply::json(['error' => 'SQL Error (Classes): Erreur interne du serveur.']);
        }

        // FETCH_BOTH: each row carries its positional key AND its column name.
        $rows = array_map(static fn (string $n): array => [0 => $n, 'classroom' => $n], $names);

        return LegacyReply::json($rows);
    }

    /** api/api.php:29-54 — the students with an enrolled fingerprint, in FETCH_BOTH shape. */
    private function apiStudents(LegacyCall $call): LegacyReply
    {
        // Answers left_thumb / right_thumb of every enrolled student of the school
        // (api/api.php:29-48). Bearer, school-bound admin, always: see schoolAdminOnly().
        $schoolId = LegacyCall::str($call->get('school_id') ?? '');
        $denied   = $this->schoolAdminOnly($call, $schoolId);
        if ($denied !== null) {
            return $denied;
        }

        $class = LegacyCall::str($call->get('class') ?? '');

        try {
            $rows = $this->device->enrolledStudents($schoolId, $class);
        } catch (\Throwable) {
            return LegacyReply::json(['error' => 'SQL Error (Students): Erreur interne du serveur.']);
        }

        $columns = ['user_id', 'full_name', 'profile_pic', 'left_thumb', 'right_thumb', 'already_sent', 'machine_ip'];
        $out     = [];
        foreach ($rows as $row) {
            $shaped = [];
            foreach ($columns as $i => $column) {
                $shaped[$i]      = $row[$column] ?? null;
                $shaped[$column] = $row[$column] ?? null;
            }
            $out[] = $shaped;
        }

        return LegacyReply::json($out);
    }

    /** api/api.php:57-89 — the JSON body, read whatever the method. */
    private function apiMarkSynced(LegacyCall $call): LegacyReply
    {
        $denied = $this->guard->openEndpoint($call, false);
        if ($denied !== null) {
            return $denied;
        }

        $ip       = LegacyCall::str($call->body('ip') ?? '');
        $userIds  = $call->body('user_ids') ?? [];
        $schoolId = LegacyCall::str($call->body('school_id') ?? '');

        if (LegacyCall::empty($ip) || LegacyCall::empty($userIds) || LegacyCall::empty($schoolId)) {
            return LegacyReply::json(['error' => 'Missing data for sync update']);
        }

        try {
            $updated = $this->device->markSynced(
                $schoolId,
                $ip,
                array_map(static fn (mixed $v): string => LegacyCall::str($v), is_array($userIds) ? array_values($userIds) : [$userIds]),
            );
        } catch (\Throwable) {
            return LegacyReply::json(['error' => 'SQL Error (Sync Update): Erreur interne du serveur.']);
        }

        return LegacyReply::json(['success' => true, 'updated_count' => $updated]);
    }

    /** api/api.php:92-108 — the staff roster, FETCH_ASSOC shape. */
    private function apiStaff(LegacyCall $call): LegacyReply
    {
        // Answers left_thumb / right_thumb of the staff roster (api/api.php:92-108).
        // Bearer, school-bound admin, always: see schoolAdminOnly().
        $schoolId = LegacyCall::str($call->get('school_id') ?? '');
        $denied   = $this->schoolAdminOnly($call, $schoolId);
        if ($denied !== null) {
            return $denied;
        }

        if (LegacyCall::empty($schoolId)) {
            return LegacyReply::json(['error' => 'school_id required']);
        }

        try {
            $rows = $this->device->staffRoster($schoolId);
        } catch (\Throwable) {
            return LegacyReply::json(['error' => 'SQL Error (Teachers/Staff): Erreur interne du serveur.']);
        }

        return LegacyReply::json($rows);
    }
}
