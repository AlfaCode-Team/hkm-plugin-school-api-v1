<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Application\Support;

/**
 * The inventory: every legacy PHP entry point the frozen clients call, and how
 * this port answers it.
 *
 * ONE LIST, THREE USES. `module.json` routes are generated from it (a test fails
 * if they differ), the published contract reports it, and the inventory table in
 * docs/PORT.md §1 is written from it. Changing an endpoint means changing it here
 * first.
 *
 * `auth` is the legacy's own gate, read from the file:
 *   none        no check at all                                  (PORT.md §3)
 *   credential  a username and password, no token                 (sign-in)
 *   refresh     a refresh token                                   (sign-in)
 *   bearer      `require_auth()`: a valid access token, and the
 *               student's ownership (api/student/_student_repo.php)
 *   admin       bearer, and the role must be `admin`              (api/admin/_admin.php)
 *   parent      bearer, and the role must be `family`/`parent`    (student/*)
 *   session     a PHP session the mobile client never holds        (the web's)
 *
 * `returnsData` marks an open endpoint whose answer carries personal, roster or
 * biometric data. That is the level `SCHOOL_API_V1_OPEN_ENDPOINTS=reads` closes.
 *
 * `routed` is false for the one entry point this port does not serve (get_logs.php).
 */
final class EndpointCatalogue
{
    /** @return list<array{id: string, path: string, file: string, methods: list<string>, auth: string, handler: string, returnsData: bool, routed: bool}> */
    public static function all(): array
    {
        $c = 'Plugins\\SchoolApiV1\\Infrastructure\\Http\\Controllers\\';

        return [
            ['id' => 'E01', 'path' => '/api_login.php', 'file' => 'api_login.php', 'methods' => ['GET', 'POST'], 'auth' => 'credential', 'handler' => $c . 'AuthController@apiLogin', 'returnsData' => false, 'routed' => true],
            ['id' => 'E02', 'path' => '/api/api.php', 'file' => 'api/api.php', 'methods' => ['GET', 'POST'], 'auth' => 'none', 'handler' => $c . 'DeviceController@dispatch', 'returnsData' => true, 'routed' => true],
            ['id' => 'E03', 'path' => '/api/auth/login.php', 'file' => 'api/auth/login.php', 'methods' => ['GET', 'POST'], 'auth' => 'credential', 'handler' => $c . 'AuthController@login', 'returnsData' => false, 'routed' => true],
            ['id' => 'E04', 'path' => '/api/auth/logout.php', 'file' => 'api/auth/logout.php', 'methods' => ['GET', 'POST'], 'auth' => 'bearer', 'handler' => $c . 'AuthController@logout', 'returnsData' => false, 'routed' => true],
            ['id' => 'E05', 'path' => '/api/auth/refresh.php', 'file' => 'api/auth/refresh.php', 'methods' => ['GET', 'POST'], 'auth' => 'refresh', 'handler' => $c . 'AuthController@refresh', 'returnsData' => false, 'routed' => true],
            ['id' => 'E06', 'path' => '/api/admin/dashboard.php', 'file' => 'api/admin/dashboard.php', 'methods' => ['GET', 'POST'], 'auth' => 'admin', 'handler' => $c . 'AdminController@dashboard', 'returnsData' => false, 'routed' => true],
            ['id' => 'E07', 'path' => '/api/admin/device.php', 'file' => 'api/admin/device.php', 'methods' => ['GET', 'POST'], 'auth' => 'admin', 'handler' => $c . 'AdminController@device', 'returnsData' => false, 'routed' => true],
            ['id' => 'E08', 'path' => '/api/admin/events.php', 'file' => 'api/admin/events.php', 'methods' => ['GET', 'POST'], 'auth' => 'admin', 'handler' => $c . 'AdminController@events', 'returnsData' => false, 'routed' => true],
            ['id' => 'E09', 'path' => '/api/admin/notifications.php', 'file' => 'api/admin/notifications.php', 'methods' => ['GET', 'POST'], 'auth' => 'admin', 'handler' => $c . 'AdminController@notifications', 'returnsData' => false, 'routed' => true],
            ['id' => 'E10', 'path' => '/api/admin/prefs.php', 'file' => 'api/admin/prefs.php', 'methods' => ['GET', 'POST'], 'auth' => 'admin', 'handler' => $c . 'AdminController@prefs', 'returnsData' => false, 'routed' => true],
            ['id' => 'E11', 'path' => '/api/admin/presence_week.php', 'file' => 'api/admin/presence_week.php', 'methods' => ['GET', 'POST'], 'auth' => 'admin', 'handler' => $c . 'AdminController@presenceWeek', 'returnsData' => false, 'routed' => true],
            ['id' => 'E12', 'path' => '/api/bus_scan.php', 'file' => 'api/bus_scan.php', 'methods' => ['GET', 'POST'], 'auth' => 'bearer', 'handler' => $c . 'StudentController@busScan', 'returnsData' => false, 'routed' => true],
            ['id' => 'E13', 'path' => '/api/getClasses.php', 'file' => 'api/getClasses.php', 'methods' => ['GET', 'POST'], 'auth' => 'session', 'handler' => $c . 'SessionController@classesSession', 'returnsData' => false, 'routed' => true],
            ['id' => 'E14', 'path' => '/api/get_archives_data.php', 'file' => 'api/get_archives_data.php', 'methods' => ['GET', 'POST'], 'auth' => 'session', 'handler' => $c . 'SessionController@archives', 'returnsData' => false, 'routed' => true],
            ['id' => 'E15', 'path' => '/api/get_classes.php', 'file' => 'api/get_classes.php', 'methods' => ['GET', 'POST'], 'auth' => 'none', 'handler' => $c . 'DeviceController@classesOpen', 'returnsData' => false, 'routed' => true],
            ['id' => 'E16', 'path' => '/api/get_logs.php', 'file' => 'api/get_logs.php', 'methods' => ['GET', 'POST'], 'auth' => 'none', 'handler' => '', 'returnsData' => false, 'routed' => false],
            ['id' => 'E17', 'path' => '/api/get_staff.php', 'file' => 'api/get_staff.php', 'methods' => ['GET', 'POST'], 'auth' => 'session', 'handler' => $c . 'SessionController@staffList', 'returnsData' => false, 'routed' => true],
            ['id' => 'E18', 'path' => '/api/get_staff_details.php', 'file' => 'api/get_staff_details.php', 'methods' => ['GET', 'POST'], 'auth' => 'session', 'handler' => $c . 'SessionController@staffDetails', 'returnsData' => false, 'routed' => true],
            ['id' => 'E19', 'path' => '/api/get_student_reintegration_data.php', 'file' => 'api/get_student_reintegration_data.php', 'methods' => ['GET', 'POST'], 'auth' => 'session', 'handler' => $c . 'SessionController@reintegration', 'returnsData' => false, 'routed' => true],
            ['id' => 'E20', 'path' => '/api/get_students.php', 'file' => 'api/get_students.php', 'methods' => ['GET', 'POST'], 'auth' => 'none', 'handler' => $c . 'DeviceController@scanLog', 'returnsData' => true, 'routed' => true],
            ['id' => 'E21', 'path' => '/api/get_teachers.php', 'file' => 'api/get_teachers.php', 'methods' => ['GET', 'POST'], 'auth' => 'session', 'handler' => $c . 'SessionController@staffList', 'returnsData' => false, 'routed' => true],
            ['id' => 'E22', 'path' => '/api/notifications/list.php', 'file' => 'api/notifications/list.php', 'methods' => ['GET', 'POST'], 'auth' => 'bearer', 'handler' => $c . 'ParentController@list', 'returnsData' => false, 'routed' => true],
            ['id' => 'E23', 'path' => '/api/notifications/register.php', 'file' => 'api/notifications/register.php', 'methods' => ['GET', 'POST'], 'auth' => 'bearer', 'handler' => $c . 'ParentController@register', 'returnsData' => false, 'routed' => true],
            ['id' => 'E24', 'path' => '/api/notifications/seen.php', 'file' => 'api/notifications/seen.php', 'methods' => ['GET', 'POST'], 'auth' => 'bearer', 'handler' => $c . 'ParentController@seen', 'returnsData' => false, 'routed' => true],
            ['id' => 'E25', 'path' => '/api/otherPayment.php', 'file' => 'api/otherPayment.php', 'methods' => ['GET', 'POST'], 'auth' => 'session', 'handler' => $c . 'SessionController@otherPayment', 'returnsData' => false, 'routed' => true],
            ['id' => 'E26', 'path' => '/api/presence/me.php', 'file' => 'api/presence/me.php', 'methods' => ['GET', 'POST'], 'auth' => 'bearer', 'handler' => $c . 'ParentController@presence', 'returnsData' => false, 'routed' => true],
            ['id' => 'E27', 'path' => '/api/reset_staff_password.php', 'file' => 'api/reset_staff_password.php', 'methods' => ['GET', 'POST'], 'auth' => 'session', 'handler' => $c . 'SessionController@resetStaffPassword', 'returnsData' => false, 'routed' => true],
            ['id' => 'E28', 'path' => '/api/save_arrival.php', 'file' => 'api/save_arrival.php', 'methods' => ['GET', 'POST'], 'auth' => 'none', 'handler' => $c . 'DeviceController@saveArrival', 'returnsData' => false, 'routed' => true],
            ['id' => 'E29', 'path' => '/api/save_attendance.php', 'file' => 'api/save_attendance.php', 'methods' => ['GET', 'POST'], 'auth' => 'none', 'handler' => $c . 'DeviceController@saveAttendance', 'returnsData' => false, 'routed' => true],
            ['id' => 'E30', 'path' => '/api/save_fingerprint.php', 'file' => 'api/save_fingerprint.php', 'methods' => ['GET', 'POST'], 'auth' => 'none', 'handler' => $c . 'DeviceController@saveFingerprint', 'returnsData' => false, 'routed' => true],
            ['id' => 'E31', 'path' => '/api/save_user.php', 'file' => 'api/save_user.php', 'methods' => ['GET', 'POST'], 'auth' => 'none', 'handler' => $c . 'DeviceController@saveUser', 'returnsData' => false, 'routed' => true],
            ['id' => 'E32', 'path' => '/api/school_privacy.php', 'file' => 'api/school_privacy.php', 'methods' => ['GET', 'POST'], 'auth' => 'session', 'handler' => $c . 'SessionController@schoolPrivacy', 'returnsData' => false, 'routed' => true],
            ['id' => 'E33', 'path' => '/api/stock_signature_confirm.php', 'file' => 'api/stock_signature_confirm.php', 'methods' => ['GET', 'POST'], 'auth' => 'none', 'handler' => $c . 'DeviceController@stockConfirm', 'returnsData' => false, 'routed' => true],
            ['id' => 'E34', 'path' => '/api/stock_signature_pending.php', 'file' => 'api/stock_signature_pending.php', 'methods' => ['GET', 'POST'], 'auth' => 'none', 'handler' => $c . 'DeviceController@stockPending', 'returnsData' => true, 'routed' => true],
            ['id' => 'E35', 'path' => '/api/student/attendance.php', 'file' => 'api/student/attendance.php', 'methods' => ['GET', 'POST'], 'auth' => 'bearer', 'handler' => $c . 'StudentController@attendance', 'returnsData' => false, 'routed' => true],
            ['id' => 'E36', 'path' => '/api/student/bulletins.php', 'file' => 'api/student/bulletins.php', 'methods' => ['GET', 'POST'], 'auth' => 'bearer', 'handler' => $c . 'StudentController@bulletins', 'returnsData' => false, 'routed' => true],
            ['id' => 'E37', 'path' => '/api/student/chat_contacts.php', 'file' => 'api/student/chat_contacts.php', 'methods' => ['GET', 'POST'], 'auth' => 'parent', 'handler' => $c . 'StudentController@chatContacts', 'returnsData' => false, 'routed' => true],
            ['id' => 'E38', 'path' => '/api/student/chat_notify.php', 'file' => 'api/student/chat_notify.php', 'methods' => ['GET', 'POST'], 'auth' => 'parent', 'handler' => $c . 'StudentController@chatNotify', 'returnsData' => false, 'routed' => true],
            ['id' => 'E39', 'path' => '/api/student/children.php', 'file' => 'api/student/children.php', 'methods' => ['GET', 'POST'], 'auth' => 'parent', 'handler' => $c . 'StudentController@children', 'returnsData' => false, 'routed' => true],
            ['id' => 'E40', 'path' => '/api/student/delay_request.php', 'file' => 'api/student/delay_request.php', 'methods' => ['GET', 'POST'], 'auth' => 'parent', 'handler' => $c . 'StudentController@requestDelay', 'returnsData' => false, 'routed' => true],
            ['id' => 'E41', 'path' => '/api/student/delays.php', 'file' => 'api/student/delays.php', 'methods' => ['GET', 'POST'], 'auth' => 'parent', 'handler' => $c . 'StudentController@delays', 'returnsData' => false, 'routed' => true],
            ['id' => 'E42', 'path' => '/api/student/feed.php', 'file' => 'api/student/feed.php', 'methods' => ['GET', 'POST'], 'auth' => 'bearer', 'handler' => $c . 'StudentController@feedSlice', 'returnsData' => false, 'routed' => true],
            ['id' => 'E43', 'path' => '/api/student/performance.php', 'file' => 'api/student/performance.php', 'methods' => ['GET', 'POST'], 'auth' => 'bearer', 'handler' => $c . 'StudentController@performance', 'returnsData' => false, 'routed' => true],
            ['id' => 'E44', 'path' => '/api/student/profile.php', 'file' => 'api/student/profile.php', 'methods' => ['GET', 'POST'], 'auth' => 'bearer', 'handler' => $c . 'StudentController@profile', 'returnsData' => false, 'routed' => true],
            ['id' => 'E45', 'path' => '/api/student/receipts.php', 'file' => 'api/student/receipts.php', 'methods' => ['GET', 'POST'], 'auth' => 'bearer', 'handler' => $c . 'StudentController@receipts', 'returnsData' => false, 'routed' => true],
            ['id' => 'E46', 'path' => '/api/update_sync_status.php', 'file' => 'api/update_sync_status.php', 'methods' => ['GET', 'POST'], 'auth' => 'none', 'handler' => $c . 'DeviceController@updateSyncStatus', 'returnsData' => false, 'routed' => true],
            ['id' => 'E47', 'path' => '/api/verify_admin_pin.php', 'file' => 'api/verify_admin_pin.php', 'methods' => ['GET', 'POST'], 'auth' => 'session', 'handler' => $c . 'SessionController@verifyAdminPin', 'returnsData' => false, 'routed' => true],
        ];
    }

    /** @return list<array{id: string, path: string, file: string, methods: list<string>, auth: string, handler: string, returnsData: bool, routed: bool}> */
    public static function routed(): array
    {
        return array_values(array_filter(self::all(), static fn (array $e): bool => $e['routed']));
    }
}
