<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Application\Services;

use Plugins\SchoolApiV1\Application\Support\LegacyReply;

/**
 * The endpoints the legacy gates with a PHP SESSION, not a bearer token: the web
 * admin's own calls, made from the browser that holds a `PHPSESSID` cookie.
 *
 * A mobile or gateway client holds no such session, so for every such client the
 * legacy takes its NO-SESSION branch, and that branch is what this class returns.
 * The session branches (the actual data) are NOT ported: they are the web's, and
 * they keep running in the legacy. PORT.md §2 lists each one and its web caller.
 *
 * ONE KNOWN CONSEQUENCE: a native client whose HTTP stack shares cookies with the
 * web view (iOS NSURLSession does by default) could in principle hold a session
 * cookie. Such a client would have received data from the legacy and receives
 * the no-session answer here. No frozen client was observed to do that, and it
 * is not verifiable from source. PORT.md §8.
 *
 * Each body and status is copied from the file's own no-session branch. The
 * citations are in LegacyClaimsTest.
 */
final class SessionEndpoints
{
    /** api/getClasses.php:5-9 — an empty list. */
    public function getClasses(): LegacyReply
    {
        return LegacyReply::json([]);
    }

    /** api/get_archives_data.php:8-12 */
    public function archives(): LegacyReply
    {
        return LegacyReply::json(['status' => 'error', 'message' => 'Paramètres manquants'], 422);
    }

    /** api/get_staff.php:11-15 and api/get_teachers.php:11-15 */
    public function staffList(): LegacyReply
    {
        return LegacyReply::json(['status' => 'error', 'message' => 'Session invalide : school_id manquant']);
    }

    /** api/get_staff_details.php:8-12 */
    public function staffDetails(): LegacyReply
    {
        return LegacyReply::json(['error' => 'Unauthorized'], 401);
    }

    /** api/get_student_reintegration_data.php:17-19 */
    public function reintegration(): LegacyReply
    {
        return LegacyReply::json(['status' => 'error', 'message' => 'Paramètres manquants'], 422);
    }

    /** api/otherPayment.php:9-14 — the session check runs before anything else. */
    public function otherPayment(): LegacyReply
    {
        return LegacyReply::json(['error' => 'School not logged in'], 403);
    }

    /** api/reset_staff_password.php:47-51 */
    public function resetStaffPassword(): LegacyReply
    {
        return LegacyReply::json(['status' => 'error', 'message' => 'Session expirée.'], 401);
    }

    /** api/school_privacy.php:31-35 */
    public function schoolPrivacy(): LegacyReply
    {
        return LegacyReply::json(['success' => false, 'error' => 'Non autorisé'], 403);
    }

    /** api/verify_admin_pin.php:8-12 */
    public function verifyAdminPin(): LegacyReply
    {
        return LegacyReply::json(['status' => 'error', 'message' => 'Unauthorized'], 401);
    }
}
