<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Application\Services;

use Plugins\SchoolApiV1\Application\Contracts\AdminRecords;
use Plugins\SchoolApiV1\Application\Contracts\BusRecords;
use Plugins\SchoolApiV1\Application\Contracts\LegacyAccounts;
use Plugins\SchoolApiV1\Application\Contracts\FamilyRecords;
use Plugins\SchoolApiV1\Application\Contracts\SchoolRecords;
use Plugins\SchoolApiV1\Application\Support\LegacyCall;
use Plugins\SchoolApiV1\Application\Support\LegacyReply;
use Plugins\SchoolApiV1\Domain\Access\StudentVisibility;
use Plugins\SchoolApiV1\Domain\School\DisconnectionNotice;
use Plugins\SchoolApiV1\Domain\School\SchoolStatus;

/**
 * The parent's and the teacher's read of a child, and the parent's own actions
 * on it: delays, chat and the school-transport state.
 *
 * Mirrors `api/student/*.php`, `api/bus_scan.php`, and the shared resolver in
 * `api/student/_student_repo.php` (`student_resolve_for_viewer`).
 *
 * THE ORDER OF CHECKS, every endpoint:
 *   method → token → role (where the file has one) → parameter → the child's
 *   ownership (404 for a child that does not exist, 403 for one that is not the
 *   viewer's) → the child's SCHOOL gate. The school gate applies to every role
 *   except super_admin.
 */
final class StudentService
{
    public function __construct(
        private readonly LegacyGuard $guard,
        private readonly FamilyRecords $family,
        private readonly SchoolRecords $school,
        private readonly AdminRecords $admin,
        private readonly BusRecords $bus,
        private readonly LegacyAccounts $accounts,
    ) {}

    /** api/student/profile.php */
    public function profile(LegacyCall $call): LegacyReply
    {
        $ctx = $this->child($call);
        if ($ctx instanceof LegacyReply) {
            return $ctx;
        }
        [$row, $studentId, $schoolId, $class] = $ctx;

        try {
            $counts = $this->family->attendanceCounts($studentId, $schoolId, $class);
            $scores = $this->family->classScores($studentId, $class, $schoolId);

            return LegacyReply::json([
                'student'     => $this->studentPublic($call, $row),
                'school'      => $this->studentSchool($call, $schoolId),
                'today'       => $this->family->today($studentId, $schoolId, $class),
                'stats'       => [
                    'presences'      => $counts['presences'],
                    'absences'       => $counts['absences'],
                    'retards'        => $counts['retards'],
                    'overallAverage' => $scores['overallAverage'],
                ],
                'weekly'      => $this->family->weekly($studentId, $schoolId),
                'classBlocks' => $scores['classBlocks'],
                'feed'        => $this->feed($call, $studentId),
                'delay'       => $this->delay($studentId),
                'details'     => self::details($row),
                'family'      => $this->studentFamily($row, $schoolId),
                'privacy'     => $this->school->privacy($schoolId),
            ]);
        } catch (\Throwable) {
            return AuthService::internal();
        }
    }

    /** api/student/attendance.php */
    public function attendance(LegacyCall $call): LegacyReply
    {
        $ctx = $this->child($call);
        if ($ctx instanceof LegacyReply) {
            return $ctx;
        }
        [$row, $studentId, $schoolId, $class] = $ctx;

        try {
            $counts = $this->family->attendanceCounts($studentId, $schoolId, $class);
            $scores = $this->family->classScores($studentId, $class, $schoolId);

            return LegacyReply::json([
                'student' => $this->studentPublic($call, $row),
                'today'   => $this->family->today($studentId, $schoolId, $class),
                'stats'   => [
                    'presences'      => $counts['presences'],
                    'absences'       => $counts['absences'],
                    'retards'        => $counts['retards'],
                    'overallAverage' => $scores['overallAverage'],
                ],
                'weekly'  => $this->family->weekly($studentId, $schoolId),
            ]);
        } catch (\Throwable) {
            return AuthService::internal();
        }
    }

    /** api/student/performance.php */
    public function performance(LegacyCall $call): LegacyReply
    {
        $ctx = $this->child($call);
        if ($ctx instanceof LegacyReply) {
            return $ctx;
        }
        [$row, $studentId, $schoolId, $class] = $ctx;

        try {
            $scores = $this->family->classScores($studentId, $class, $schoolId);

            return LegacyReply::json([
                'student'        => $this->studentPublic($call, $row),
                'overallAverage' => $scores['overallAverage'],
                'classBlocks'    => $scores['classBlocks'],
            ]);
        } catch (\Throwable) {
            return AuthService::internal();
        }
    }

    /** api/student/feed.php */
    public function feedSlice(LegacyCall $call): LegacyReply
    {
        $ctx = $this->child($call);
        if ($ctx instanceof LegacyReply) {
            return $ctx;
        }

        try {
            return LegacyReply::json(['items' => $this->feed($call, $ctx[1])]);
        } catch (\Throwable) {
            return AuthService::internal();
        }
    }

    /** api/student/bulletins.php */
    public function bulletins(LegacyCall $call): LegacyReply
    {
        $ctx = $this->child($call);
        if ($ctx instanceof LegacyReply) {
            return $ctx;
        }
        [$row, $studentId] = $ctx;

        try {
            $items = array_map(static function (array $b) use ($call): array {
                $pdf = (string) ($b['pdf_path'] ?? '');
                // Absolute-ize a relative path; an absolute URL is left as it is.
                if ($pdf !== '' && !preg_match('#^https?://#i', $pdf)) {
                    $pdf = $call->originUrl($pdf);
                }

                return [
                    'id'           => (int) ($b['id'] ?? 0),
                    'classLevel'   => (string) ($b['class_level'] ?? ''),
                    'period'       => (string) ($b['period'] ?? ''),
                    'pdfUrl'       => $pdf,
                    'academicYear' => (string) ($b['academic_year'] ?? ''),
                    'sharedBy'     => (string) ($b['shared_by'] ?? ''),
                    'sharedAt'     => (string) ($b['shared_at'] ?? ''),
                    'isOpened'     => ((int) ($b['is_opened'] ?? 1)) === 1,
                ];
            }, $this->family->bulletins($studentId));

            return LegacyReply::json([
                'student' => $this->studentPublic($call, $row),
                'items'   => $items,
            ]);
        } catch (\Throwable) {
            return AuthService::internal();
        }
    }

    /** api/student/receipts.php */
    public function receipts(LegacyCall $call): LegacyReply
    {
        $ctx = $this->child($call);
        if ($ctx instanceof LegacyReply) {
            return $ctx;
        }
        [$row, $studentId, $schoolId] = $ctx;

        try {
            $items = array_map(static function (array $r): array {
                $date = (string) ($r['payment_date'] ?? '');
                if ($date === '') {
                    $date = (string) ($r['time_inserted'] ?? '');
                }

                return [
                    'paymentId'  => (string) ($r['payment_id'] ?? ''),
                    'date'       => $date,
                    'motife'     => (string) ($r['motife'] ?? ''),
                    'amount'     => (float) ($r['payment'] ?? 0),
                    'balance'    => (float) ($r['balance'] ?? 0),
                    'currency'   => (string) ($r['currency'] ?? 'USD'),
                    'schoolYear' => (string) ($r['school_year'] ?? ''),
                ];
            }, $this->family->receipts($studentId));

            return LegacyReply::json([
                'student'      => $this->studentPublic($call, $row),
                'school'       => $this->studentSchool($call, $schoolId),
                'items'        => $items,
                'rates'        => $this->school->rates($schoolId),
                'monthTracker' => $this->family->monthTracker($studentId, $schoolId),
            ]);
        } catch (\Throwable) {
            return AuthService::internal();
        }
    }

    /** api/student/children.php — the parent's children. */
    public function children(LegacyCall $call): LegacyReply
    {
        $auth = $this->parentAuth($call, 'GET');
        if ($auth instanceof LegacyReply) {
            return $auth;
        }

        try {
            $items = array_map(function (array $row) use ($call): array {
                $item               = $this->studentPublic($call, $row);
                $item['schoolName'] = (string) ($row['_school_name'] ?? '');

                $down = SchoolStatus::isDisconnected($row['_school_status'] ?? null);
                $item['schoolDisconnected'] = $down;

                if ($down) {
                    $item['disconnectedInfo'] = array_merge(
                        ['scope' => 'student', 'message' => DisconnectionNotice::MESSAGE_STUDENT],
                        DisconnectionNotice::payload([
                            'school_id'   => (string) ($row['school_id'] ?? ''),
                            'school_name' => (string) ($row['_school_name'] ?? ''),
                        ]),
                    );
                }

                return $item;
            }, $this->family->childrenOf((string) ($auth['sub'] ?? '')));

            return LegacyReply::json(['items' => $items]);
        } catch (\Throwable) {
            return AuthService::internal();
        }
    }

    /** api/student/delays.php — every delay request of the family. */
    public function delays(LegacyCall $call): LegacyReply
    {
        $auth = $this->parentAuth($call, 'GET');
        if ($auth instanceof LegacyReply) {
            return $auth;
        }

        try {
            $items = array_map(static fn (array $r): array => [
                'id'           => (int) ($r['id'] ?? 0),
                'studentId'    => (string) ($r['student_id'] ?? ''),
                'studentName'  => (string) ($r['student_name'] ?? ''),
                'className'    => (string) ($r['class_name'] ?? ''),
                'amountUsd'    => (float) ($r['amount_usd'] ?? 0),
                'expiryDate'   => (string) ($r['expiry_date'] ?? ''),
                'reason'       => (string) ($r['reason'] ?? ''),
                'status'       => (string) ($r['status'] ?? 'pending'),
                'timeInserted' => (string) ($r['time_inserted'] ?? ''),
            ], $this->family->delaysOf((string) ($auth['sub'] ?? '')));

            return LegacyReply::json(['items' => $items]);
        } catch (\Throwable) {
            return AuthService::internal();
        }
    }

    /** api/student/delay_request.php — POST { studentIds, amount, expiry, reason } */
    public function requestDelay(LegacyCall $call): LegacyReply
    {
        $auth = $this->parentAuth($call, 'POST');
        if ($auth instanceof LegacyReply) {
            return $auth;
        }

        $studentIds = $call->body('studentIds') ?? [];
        $amount     = (float) ($call->body('amount') ?? 0);
        $expiry     = trim(LegacyCall::str($call->body('expiry') ?? ''));
        $reason     = trim(LegacyCall::str($call->body('reason') ?? ''));

        if (!is_array($studentIds) || count($studentIds) === 0) {
            return LegacyReply::error(400, 'Sélectionnez au moins un élève.', 'no_student');
        }
        if ($amount <= 0) {
            return LegacyReply::error(400, 'Montant invalide.', 'bad_amount');
        }
        if ($expiry === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiry) !== 1) {
            return LegacyReply::error(400, "Date d'expiration invalide.", 'bad_expiry');
        }
        if (strtotime($expiry) < strtotime(date('Y-m-d'))) {
            return LegacyReply::error(400, "La date d'expiration doit être future.", 'past_expiry');
        }
        if ($reason === '') {
            return LegacyReply::error(400, 'La raison est obligatoire.', 'no_reason');
        }

        try {
            $ids    = array_map(static fn (mixed $v): string => LegacyCall::str($v), array_values($studentIds));
            $result = $this->family->requestDelay((string) ($auth['sub'] ?? ''), $ids, $amount, $expiry, $reason);
        } catch (\Throwable) {
            return AuthService::internal();
        }

        if ($result === null) {
            return LegacyReply::error(400, 'Aucun élève valide trouvé.', 'no_valid_student');
        }

        return LegacyReply::json([
            'success'  => true,
            'inserted' => $result['inserted'],
            'skipped'  => $result['skipped'],
            'message'  => "Demande envoyée, en attente d'approbation...",
        ]);
    }

    /** api/student/chat_contacts.php — the parent's chat identity and contacts. */
    public function chatContacts(LegacyCall $call): LegacyReply
    {
        $auth = $this->parentAuth($call, 'GET');
        if ($auth instanceof LegacyReply) {
            return $auth;
        }
        $familyId = (string) ($auth['sub'] ?? '');

        try {
            return LegacyReply::json([
                'userId'   => 'P_' . $familyId,
                'contacts' => $this->chatContactsOf($call, $familyId),
            ]);
        } catch (\Throwable) {
            return AuthService::internal();
        }
    }

    /** api/student/chat_notify.php — POST { receiverId, conversationId, text } */
    public function chatNotify(LegacyCall $call): LegacyReply
    {
        $auth = $this->parentAuth($call, 'POST');
        if ($auth instanceof LegacyReply) {
            return $auth;
        }
        $familyId = (string) ($auth['sub'] ?? '');

        $receiverId = trim(LegacyCall::str($call->body('receiverId') ?? ''));
        // Only administration recipients get this push.
        if (strncmp($receiverId, 'A_', 2) !== 0 || strlen($receiverId) < 3) {
            return LegacyReply::json(['success' => true, 'notified' => 0]);
        }
        $schoolId = substr($receiverId, 2);

        try {
            // The family must have a child in that school, so nobody can spam
            // another school's administration.
            $hasChild = false;
            foreach ($this->family->childrenOf($familyId) as $row) {
                if ((string) ($row['school_id'] ?? '') === $schoolId) {
                    $hasChild = true;
                    break;
                }
            }
            if (!$hasChild) {
                return LegacyReply::json(['success' => true, 'notified' => 0]);
            }

            $fam  = $this->parentRow($familyId);
            $name = trim((string) ($fam['parent_name'] ?? ''));
            $who  = 'Parent' . ($name !== '' ? ' · ' . $name : '');

            $preview = trim(LegacyCall::str($call->body('text') ?? ''));
            $body    = $who . ($preview !== '' ? ' : ' . mb_substr($preview, 0, 140) : '');

            // AdminNotifier::notify never lets a failure into its caller, so a
            // failed write is reported as the legacy reports it: notified 1.
            try {
                $this->admin->notifyAdmin($schoolId, 'messages', 'Nouveau message', $body, [
                    'conversationId' => LegacyCall::str($call->body('conversationId') ?? ''),
                    'senderId'       => 'P_' . $familyId,
                ]);
            } catch (\Throwable) {
                // Best effort, as the legacy is: the request is not failed by a
                // notification that could not be recorded.
            }

            return LegacyReply::json(['success' => true, 'notified' => 1]);
        } catch (\Throwable) {
            return AuthService::internal();
        }
    }

    /** api/bus_scan.php — GET ?jms= : where my child is on the school bus. */
    public function busScan(LegacyCall $call): LegacyReply
    {
        if ($call->isMethod('POST')) {
            return LegacyReply::error(
                405,
                "Le pointage du bus est fait par le chauffeur, depuis son terminal. "
                . "Cette adresse permet seulement de consulter l'état de votre enfant.",
                'read_only',
            );
        }
        if (!$call->isMethod('GET')) {
            return LegacyReply::error(405, 'Méthode non autorisée.', 'method_not_allowed');
        }

        $auth = $this->guard->requireAuth($call);
        if ($auth instanceof LegacyReply) {
            return $auth;
        }

        $studentId = trim(LegacyCall::str($call->get('jms') ?? $call->get('student_id') ?? ''));
        if ($studentId === '') {
            return LegacyReply::error(400, 'Identifiant élève manquant.', 'missing_student_id');
        }

        try {
            $row = $this->visibleChild($auth, $studentId);
            if ($row instanceof LegacyReply) {
                return $row;
            }
            $schoolId = (string) ($row['school_id'] ?? '');

            $passenger = $this->bus->passengerOf($schoolId, $studentId);
            if ($passenger === null || (int) ($passenger['active'] ?? 0) !== 1) {
                return LegacyReply::json([
                    'enrolled' => false,
                    'state'    => 'NOT_ENROLLED',
                    'events'   => [],
                    'student'  => $this->studentPublic($call, $row),
                ]);
            }

            $events = $this->bus->eventsToday($schoolId, (string) ($passenger['u_id'] ?? ''));
            $last   = $events !== [] ? end($events) : null;
            $state  = $last !== null ? (string) ($last['event'] ?? '') : 'OFF_BUS';

            return LegacyReply::json([
                'enrolled' => true,
                'state'    => $state,
                'since'    => $last['scanned_at'] ?? null,
                'route'    => [
                    'name'         => $passenger['route_name'] ?? null,
                    'plate'        => $passenger['plate'] ?? null,
                    'pickup_point' => $passenger['pickup_point'] ?? null,
                    'departure'    => $passenger['departure_time'] ?? null,
                    'return'       => $passenger['return_time'] ?? null,
                ],
                'events'   => array_map(static fn (array $e): array => [
                    'event'     => $e['event'] ?? null,
                    'at'        => $e['scanned_at'] ?? null,
                    'direction' => $e['direction'] ?? null,
                    'manual'    => ($e['source'] ?? '') === 'driver_manual',
                ], $events),
                'student'  => $this->studentPublic($call, $row),
            ]);
        } catch (\Throwable) {
            return LegacyReply::error(500, "L'état du transport n'a pas pu être lu.", 'server_error');
        }
    }

    // ── the shared resolver ───────────────────────────────────────────────────

    /**
     * Token, method, `jms`, the child's ownership and school gate. Returns
     * [row, studentId, schoolId, class] or the reply that ends the request.
     *
     * @return array{0: array<string, mixed>, 1: string, 2: string, 3: string}|LegacyReply
     */
    private function child(LegacyCall $call): array|LegacyReply
    {
        if (!$call->isMethod('GET')) {
            return LegacyReply::error(405, 'Méthode non autorisée.', 'method_not_allowed');
        }

        $auth = $this->guard->requireAuth($call);
        if ($auth instanceof LegacyReply) {
            return $auth;
        }

        $studentId = trim(LegacyCall::str($call->get('jms') ?? ''));
        if ($studentId === '') {
            return LegacyReply::error(400, 'Identifiant élève manquant.', 'missing_student_id');
        }

        $row = $this->visibleChild($auth, $studentId);
        if ($row instanceof LegacyReply) {
            return $row;
        }

        return [
            $row,
            $studentId,
            (string) ($row['school_id'] ?? ''),
            (string) ($row['class'] ?? ''),
        ];
    }

    /**
     * `student_resolve_for_viewer()`: the child the viewer may see, after the
     * school gate. The ownership test is StudentVisibility's.
     *
     * @param array<string, mixed> $auth
     * @return array<string, mixed>|LegacyReply
     */
    private function visibleChild(array $auth, string $studentId): array|LegacyReply
    {
        $role = (string) ($auth['role'] ?? '');
        $sub  = (string) ($auth['sub'] ?? '');

        try {
            $row = $this->family->studentRow($studentId);
        } catch (\Throwable) {
            return AuthService::internal();
        }

        if ($row === null) {
            return LegacyReply::error(404, 'Élève introuvable.', 'student_not_found');
        }

        if (StudentVisibility::forViewer($role, $sub, $row) === StudentVisibility::NOT_YOURS) {
            return LegacyReply::error(403, 'Vous n’êtes pas autorisé à voir cet élève.', 'forbidden');
        }

        if ($role !== 'super_admin') {
            $schoolId = (string) ($row['school_id'] ?? '');
            $school   = $schoolId === '' ? null : $this->schoolRow($schoolId);
            $denied   = $this->guard->studentSchoolGate($school);
            if ($denied !== null) {
                return $denied;
            }
        }

        return $row;
    }

    /**
     * The token, the method, and the parent role (`family` or `parent`).
     *
     * @return array<string, mixed>|LegacyReply
     */
    private function parentAuth(LegacyCall $call, string $method): array|LegacyReply
    {
        if (!$call->isMethod($method)) {
            return LegacyReply::error(405, 'Méthode non autorisée.', 'method_not_allowed');
        }

        $auth = $this->guard->requireAuth($call);
        if ($auth instanceof LegacyReply) {
            return $auth;
        }

        if (!in_array((string) ($auth['role'] ?? ''), ['parent', 'family'], true)) {
            return LegacyReply::error(403, 'Réservé aux comptes parents.', 'forbidden');
        }

        return $auth;
    }

    // ── wire shapes ───────────────────────────────────────────────────────────

    /** api/student/_student_repo.php:147-167 `student_public()`. */
    private function studentPublic(LegacyCall $call, array $row): array
    {
        $pic      = (string) ($row['profile_pic'] ?? '');
        $hasPhoto = $pic !== ''
            && strtolower($pic) !== 'default.png'
            && $this->assetExists('uploads/profile/Mini/' . $pic);

        return [
            'studentUniqid' => (string) ($row['student_uniqid'] ?? ''),
            'uId'           => (string) ($row['u_id'] ?? ''),
            'fullName'      => (string) ($row['full_name'] ?? ''),
            'class'         => (string) ($row['class'] ?? ''),
            'profilePic'    => $hasPhoto ? $call->assetUrl('uploads/profile/Mini/' . $pic) : null,
            'schoolId'      => (string) ($row['school_id'] ?? ''),
            'status'        => (string) ($row['status'] ?? 'active'),
            'createdAt'     => (string) ($row['created_at'] ?? ''),
        ];
    }

    /** api/student/_student_repo.php:169-187 `student_school()`. */
    private function studentSchool(LegacyCall $call, string $schoolId): ?array
    {
        $r = $schoolId === '' ? null : $this->schoolRow($schoolId);
        if ($r === null) {
            return null;
        }

        return [
            'schoolId'    => (string) ($r['school_id'] ?? ''),
            'schoolName'  => (string) ($r['school_name'] ?? ''),
            'schoolLogo'  => !empty($r['school_logo']) ? $call->assetUrl('uploads/logo/Mini/' . $r['school_logo']) : null,
            'schoolMotto' => (string) ($r['school_motto'] ?? ''),
            'status'      => (string) ($r['status'] ?? ''),
        ];
    }

    /** api/student/_student_repo.php:720-739 `student_details()`. */
    private static function details(array $r): array
    {
        $bd = !empty($r['birth_date']) ? date('d/m/Y', strtotime((string) $r['birth_date'])) : '';

        return [
            'class'            => (string) ($r['class'] ?? ''),
            'classLevel'       => (string) ($r['class_level'] ?? ''),
            'yearAttended'     => (string) ($r['year_attended'] ?? ''),
            'previousSchool'   => (string) ($r['previous_school'] ?? ''),
            'gender'           => (string) ($r['gender'] ?? ''),
            'birthDate'        => $bd,
            'nationality'      => (string) ($r['nationality'] ?? ''),
            'location'         => (string) ($r['student_location'] ?? ''),
            'phone'            => (string) ($r['phone'] ?? ''),
            'bloodType'        => (string) ($r['blood_type'] ?? ''),
            'illnesses'        => (string) ($r['illnesses'] ?? ''),
            'allergies'        => (string) ($r['allergies'] ?? ''),
            'emergencyContact' => (string) ($r['emergency_contact'] ?? ''),
        ];
    }

    /** api/student/_student_repo.php:741-763 `student_family()`. */
    private function studentFamily(array $row, string $schoolId): ?array
    {
        $familyId = (string) ($row['family_id'] ?? '');
        if ($familyId === '') {
            return null;
        }
        $f = $this->family->familyRow($familyId, $schoolId);
        if ($f === null) {
            return null;
        }

        return [
            'parentName'      => (string) ($f['parent_name'] ?? ''),
            'parentPhone'     => (string) ($f['parent_phone'] ?? ''),
            'parentEmail'     => (string) ($f['parent_email'] ?? ''),
            'parentAddress'   => (string) ($f['parent_address'] ?? ''),
            'guardianName'    => (string) ($f['guardian_name'] ?? ''),
            'guardianPhone'   => (string) ($f['guardian_phone'] ?? ''),
            'guardianEmail'   => (string) ($f['guardian_email'] ?? ''),
            'guardianAddress' => (string) ($f['guardian_address'] ?? ''),
        ];
    }

    /** api/student/_student_repo.php:506-535 `student_feed()` — the approved posts, mapped. */
    private function feed(LegacyCall $call, string $studentId): array
    {
        return array_map(static fn (array $p): array => [
            'postId'      => $p['post_id'] ?? null,
            'schoolName'  => (string) ($p['school_name'] ?? ''),
            'schoolLogo'  => !empty($p['school_logo']) ? $call->assetUrl('uploads/logo/Mini/' . $p['school_logo']) : null,
            'textContent' => (string) ($p['text_content'] ?? ''),
            'imageName'   => !empty($p['image_name']) ? $call->assetUrl('uploads/posts/' . $p['image_name']) : null,
            'createdAt'   => (string) ($p['created_at'] ?? ''),
        ], $this->family->feed($studentId));
    }

    /** api/student/_student_repo.php:537-562 `student_delay()` — the latest delay, mapped. */
    private function delay(string $studentId): ?array
    {
        $r = $this->family->delay($studentId);
        if ($r === null) {
            return null;
        }

        return [
            'status'       => (string) ($r['status'] ?? 'pending'),
            'amountUsd'    => (float) ($r['amount_usd'] ?? 0),
            'expiryDate'   => $r['expiry_date'] ?? null,
            'reason'       => $r['reason'] ?? null,
            'timeInserted' => $r['time_inserted'] ?? null,
        ];
    }

    /** api/student/_student_repo.php:605-655 `chat_contacts()`: two entries per school. */
    private function chatContactsOf(LegacyCall $call, string $familyId): array
    {
        $seen = [];
        $out  = [];

        foreach ($this->family->childrenOf($familyId) as $row) {
            $sid = (string) ($row['school_id'] ?? '');
            if ($sid === '' || isset($seen[$sid])) {
                continue;
            }
            $seen[$sid] = true;

            $schoolName = (string) (($row['_school_name'] ?? null) ?? 'École');
            $logo       = !empty($row['_school_logo'] ?? null)
                ? $call->assetUrl('uploads/logo/Mini/' . $row['_school_logo'])
                : null;

            $out[] = [
                'id'       => 'A_' . $sid,
                'schoolId' => $sid,
                'name'     => $schoolName . ' - Administration',
                'logo'     => $logo,
                'kind'     => 'admin',
            ];
            $out[] = [
                'id'       => 'G_PARENTS_' . $sid,
                'schoolId' => $sid,
                'name'     => 'Admin & Groupe Parents - ' . $schoolName,
                'logo'     => $logo,
                'kind'     => 'group',
            ];
        }

        return $out;
    }

    /** The family row, for the parent's display name. An absent row is empty. */
    private function parentRow(string $familyId): array
    {
        try {
            return $this->accounts->familyAccount($familyId) ?? [];
        } catch (\Throwable) {
            return [];
        }
    }

    private function assetExists(string $relative): bool
    {
        try {
            return $this->school->assetExists($relative);
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return array<string, mixed>|null */
    private function schoolRow(string $schoolId): ?array
    {
        try {
            return $this->school->schoolRow($schoolId);
        } catch (\Throwable) {
            return null;
        }
    }
}
