# Porting `school.api_v1`

This is the port of the legacy Elimu `/api/**` surface: the endpoints the React Native app and the ElimuGateway desktop client call. The wire format is the specification. Where the legacy is wrong, the port reproduces it, and this document says so.

Read §1 first. It is the contract between you and the next engineer.

## 1. The inventory

The scaffold claimed "53 endpoints". Counting the files, that number includes helpers. The real count:

- `public/api/**` holds **53 `.php` files**. Seven of them are helpers, not endpoints: `api/_bootstrap.php`, `api/admin/_admin.php`, `api/student/_student_repo.php`, and four under `api/services/` (`AdminNotifier.php`, `AdminWatcher.php`, `NotificationDispatcher.php`, `firebase_credentials.php`).
- That leaves **46 endpoint files under `/api`**, plus **`api_login.php`** at the web root, which ROUTING.md §4 counts as frozen. Total: **47 PHP entry points**.
- Of those, **46 are routed** by this port. `api/get_logs.php` is not: it is a 17-line static HTML fragment with a script that calls `localhost:8567` and has no server logic. There is nothing to port.
- `api/v1/attendance/test.html` is a static test page, not an endpoint.
- Some files serve several operations. `api/api.php` has four actions, and `api/admin/events.php` has five. Those are described in the notes to their rows, not counted as separate endpoints.

The table below is generated from `Application/Support/EndpointCatalogue.php`. The same file generates `module.json`, and a test fails if they differ. A "Methods (legacy)" value is what the legacy file itself accepts, read from its `require_method` calls or from the absence of one. Every routed entry is declared at GET and POST so that the 405 the legacy answers for a wrong method comes from the controller (see §4, D-02).

| ID | Path | Legacy file | Methods (legacy) | Auth (legacy) | Port handler | Routed |
|---|---|---|---|---|---|---|
| E01 | `/api_login.php` | `api_login.php` | POST | credential | `AuthController@apiLogin` | yes |
| E02 | `/api/api.php` | `api/api.php` | any (GET action / POST action) | none | `DeviceController@dispatch` | yes |
| E03 | `/api/auth/login.php` | `api/auth/login.php` | POST | credential | `AuthController@login` | yes |
| E04 | `/api/auth/logout.php` | `api/auth/logout.php` | POST | bearer | `AuthController@logout` | yes |
| E05 | `/api/auth/refresh.php` | `api/auth/refresh.php` | POST | refresh | `AuthController@refresh` | yes |
| E06 | `/api/admin/dashboard.php` | `api/admin/dashboard.php` | GET | admin | `AdminController@dashboard` | yes |
| E07 | `/api/admin/device.php` | `api/admin/device.php` | POST | admin | `AdminController@device` | yes |
| E08 | `/api/admin/events.php` | `api/admin/events.php` | GET (reads), POST (writes) | admin | `AdminController@events` | yes |
| E09 | `/api/admin/notifications.php` | `api/admin/notifications.php` | GET; POST (actions) | admin | `AdminController@notifications` | yes |
| E10 | `/api/admin/prefs.php` | `api/admin/prefs.php` | GET; POST | admin | `AdminController@prefs` | yes |
| E11 | `/api/admin/presence_week.php` | `api/admin/presence_week.php` | GET | admin | `AdminController@presenceWeek` | yes |
| E12 | `/api/bus_scan.php` | `api/bus_scan.php` | GET (POST refused, 405 read_only) | bearer | `StudentController@busScan` | yes |
| E13 | `/api/getClasses.php` | `api/getClasses.php` | any | session | `SessionController@classesSession` | yes |
| E14 | `/api/get_archives_data.php` | `api/get_archives_data.php` | any | session | `SessionController@archives` | yes |
| E15 | `/api/get_classes.php` | `api/get_classes.php` | any | none | `DeviceController@classesOpen` | yes |
| E16 | `/api/get_logs.php` | `api/get_logs.php` |  | none | — | no |
| E17 | `/api/get_staff.php` | `api/get_staff.php` | any | session | `SessionController@staffList` | yes |
| E18 | `/api/get_staff_details.php` | `api/get_staff_details.php` | any | session | `SessionController@staffDetails` | yes |
| E19 | `/api/get_student_reintegration_data.php` | `api/get_student_reintegration_data.php` | any | session | `SessionController@reintegration` | yes |
| E20 | `/api/get_students.php` | `api/get_students.php` | any | none | `DeviceController@scanLog` | yes |
| E21 | `/api/get_teachers.php` | `api/get_teachers.php` | any | session | `SessionController@staffList` | yes |
| E22 | `/api/notifications/list.php` | `api/notifications/list.php` | GET | bearer | `ParentController@list` | yes |
| E23 | `/api/notifications/register.php` | `api/notifications/register.php` | POST | bearer | `ParentController@register` | yes |
| E24 | `/api/notifications/seen.php` | `api/notifications/seen.php` | POST | bearer | `ParentController@seen` | yes |
| E25 | `/api/otherPayment.php` | `api/otherPayment.php` | any | session | `SessionController@otherPayment` | yes |
| E26 | `/api/presence/me.php` | `api/presence/me.php` | GET | bearer | `ParentController@presence` | yes |
| E27 | `/api/reset_staff_password.php` | `api/reset_staff_password.php` | any | session | `SessionController@resetStaffPassword` | yes |
| E28 | `/api/save_arrival.php` | `api/save_arrival.php` | any | none | `DeviceController@saveArrival` | yes |
| E29 | `/api/save_attendance.php` | `api/save_attendance.php` | any (form via $_POST) | none | `DeviceController@saveAttendance` | yes |
| E30 | `/api/save_fingerprint.php` | `api/save_fingerprint.php` | any (JSON body) | none | `DeviceController@saveFingerprint` | yes |
| E31 | `/api/save_user.php` | `api/save_user.php` | POST (other: silent) | none | `DeviceController@saveUser` | yes |
| E32 | `/api/school_privacy.php` | `api/school_privacy.php` | any | session | `SessionController@schoolPrivacy` | yes |
| E33 | `/api/stock_signature_confirm.php` | `api/stock_signature_confirm.php` | any | none | `DeviceController@stockConfirm` | yes |
| E34 | `/api/stock_signature_pending.php` | `api/stock_signature_pending.php` | any | none | `DeviceController@stockPending` | yes |
| E35 | `/api/student/attendance.php` | `api/student/attendance.php` | GET | bearer | `StudentController@attendance` | yes |
| E36 | `/api/student/bulletins.php` | `api/student/bulletins.php` | GET | bearer | `StudentController@bulletins` | yes |
| E37 | `/api/student/chat_contacts.php` | `api/student/chat_contacts.php` | GET | parent | `StudentController@chatContacts` | yes |
| E38 | `/api/student/chat_notify.php` | `api/student/chat_notify.php` | POST | parent | `StudentController@chatNotify` | yes |
| E39 | `/api/student/children.php` | `api/student/children.php` | GET | parent | `StudentController@children` | yes |
| E40 | `/api/student/delay_request.php` | `api/student/delay_request.php` | POST | parent | `StudentController@requestDelay` | yes |
| E41 | `/api/student/delays.php` | `api/student/delays.php` | GET | parent | `StudentController@delays` | yes |
| E42 | `/api/student/feed.php` | `api/student/feed.php` | GET | bearer | `StudentController@feedSlice` | yes |
| E43 | `/api/student/performance.php` | `api/student/performance.php` | GET | bearer | `StudentController@performance` | yes |
| E44 | `/api/student/profile.php` | `api/student/profile.php` | GET | bearer | `StudentController@profile` | yes |
| E45 | `/api/student/receipts.php` | `api/student/receipts.php` | GET | bearer | `StudentController@receipts` | yes |
| E46 | `/api/update_sync_status.php` | `api/update_sync_status.php` | POST (other: silent) | none | `DeviceController@updateSyncStatus` | yes |
| E47 | `/api/verify_admin_pin.php` | `api/verify_admin_pin.php` | any | session | `SessionController@verifyAdminPin` | yes |

Auth values: `none` = no check in the file (§3); `credential` = username and password, no token; `refresh` = a refresh token; `bearer` = `require_auth()` plus the per-child ownership check; `admin` = bearer, with the role `admin`; `parent` = bearer, with the role `family` or `parent`; `session` = a PHP session that no mobile client holds (§2).

Operations inside files: `api/api.php` (`get_classes`, `get_students`, `mark_synced`, `get_teachers_staff`); `api/admin/events.php` (GET `month`, GET `upcoming`, POST `create`, `update`, `delete`); `api/admin/notifications.php` (GET list, POST `seen`, `seen_all`); `api/admin/prefs.php` (GET, POST).

## 2. Which sibling answers which endpoint

Each sibling contract was opened and its method list read. Nothing was inferred from a method name.

| Endpoint family | Sibling that could answer | Used? | Why |
|---|---|---|---|
| `save_attendance.php` (E29) | `school.attendance` `recordScan()` returns a `ScanReceipt` | **Yes**, `AttendanceScanIntake` | One-to-one on accepted, message and linked accounts. The scan-day rules are the sibling's. |
| `get_staff_details.php` (E18) | `school.people` `findStaff()` | No | The people contract withholds the PIN and the password by design. The legacy's session branch is the only place `pass` is read, and that branch is not ported (§2.1). |
| `reset_staff_password.php` (E27) | `school.people` `resetPassword()` | No | Session-gated. A bearer client never reaches the data branch. |
| `school_privacy.php` (E32) | `school.directory` `privacy()` and `setPrivacy()` | No | Session-gated. |
| `verify_admin_pin.php` (E47) | `school.directory` `verifyPin()` | No | Session-gated. |
| `get_archives_data.php` (E14) | `school.archives` `archivedPeople()` | No | Session-gated. |
| `otherPayment.php` (E25) | `school.fees` `receivePayment()` | No | Session-gated, and it moves money. |
| `get_student_reintegration_data.php` (E19) | `school.bulletin` `rankings()` | No | Session-gated. |
| Student profile, attendance, performance, feed, receipts, bulletins (E35, E36, E42-E45) | attendance, grading, feed, fees, bulletin contracts | No | Each contract answers one slice, and each slice's DTO has fields the legacy shapes differently. The composite fragments (`today`, `weekly`, class blocks, month tracker) are the legacy's own rules. Re-deriving them here would duplicate them, so they sit behind the `FamilyRecords` port. |
| Parent ownership (`family_id` on the student row) | none | No | No sibling publishes the family-to-pupil link. |
| Parent accounts (`families`), staff and teacher passwords | none | No | `school.people` withholds credentials by design. No other plugin owns these columns. |
| Admin calendar (E08) | `school.calendar` `events()`, `upcoming()`, `schedule()`, `changeEvent()`, `cancelEvent()` | No | The legacy `elimu_events` table is scoped by `owner_key`, which separates the admin's calendar from the web's. The calendar contract has no such scope, so it is not a drop-in. |
| Notifications history (E22-E24), admin notifications and prefs (E09, E10) | none | No | Legacy-only tables and the legacy notifier. |
| Bus state (E12) | `school.transport` | No | Its contract records what a driver saw. It has no per-pupil "on the bus" read. |
| Stock signatures (E33, E34) | none | No | No stocks plugin exists in this workspace. |
| Biometric enrolment and sync (E28, E30, E31, E46, `mark_synced`) | none | No | The `users` table is written by the legacy only. |
| School status gate (every bearer endpoint) | `school.directory` `profile()` | No | `profile()` requires a kernel `Identity`, which a legacy bearer token does not carry. The gate is therefore a port (`SchoolStatusGate`), and §5 says what its default does. |

### 2.1 The endpoints that no contract can serve

Every endpoint in the table is answered by this port, but not every answer is real data. Three groups never get data from this port:

- **Session-only, 10 endpoints** (E13, E14, E17, E18, E19, E21, E25, E27, E32, E47). The legacy answers a request that holds a PHP session with the data. A mobile client holds no session, so the legacy takes its no-session branch, and this port returns that branch and nothing else (`Application/Services/SessionEndpoints.php`). The data branches stay in the legacy, where the web uses them. One consequence to watch: `get_staff_details.php` is the only place the staff PIN is shown, and the PIN is withheld from this port by construction.
- **Composite reads answered by the unwired defaults** (§5) until a project adapter exists.
- **Writes with no adapter**, which fail loudly rather than pretend (§5).

## 3. Endpoints with NO authentication

The list below is enforced by `LegacyClaimsTest::the_unauthenticated_endpoints_are_the_ten_the_security_review_lists`, and each entry is checked against its file by `an_open_endpoint_takes_no_token_in_its_own_file`. That test reads the legacy file and asserts that it calls neither `require_auth` nor `bearer_token` and never reads `$_SESSION`. The ten endpoints:

| Endpoint | What it does without a token | Evidence |
|---|---|---|
| `api/api.php` (E02) | Four actions. `get_classes` lists class names. `get_students` lists the enrolled students with their fingerprint templates. `get_teachers_staff` lists the staff roster with templates. `mark_synced` writes. | `api/api.php:15-25`, `api/api.php:29-54` |
| `api/get_classes.php` (E15) | The class list with arrival and departure times, for any `school_id` the caller supplies. | `api/get_classes.php:7-9` |
| `api/get_students.php` (E20) | The day's attendance log, every row, across **every school in the database**. The `school_id` is checked for presence and then not used in the query. | `api/get_students.php:6-14`, `api/get_students.php:91-98` |
| `api/save_arrival.php` (E28) | Writes arrival and departure times for any class, teacher or staff id. | `api/save_arrival.php:13-16` |
| `api/save_attendance.php` (E29) | Records attendance scans for any person. | `api/save_attendance.php:238` |
| `api/save_fingerprint.php` (E30) | Writes a fingerprint template for a `userid`. The row has **no school column**, so the write is global. | `api/save_fingerprint.php:11-14` |
| `api/save_user.php` (E31) | Writes the left and right thumb templates of a user, for any school. | `api/save_user.php:12` |
| `api/stock_signature_confirm.php` (E33) | Records a fingerprint verdict and names the student it matched. | `api/stock_signature_confirm.php:124-160` |
| `api/stock_signature_pending.php` (E34) | **Returns every enrolled fingerprint template of the school** to anyone who knows the school id. This is the most serious finding in this module. The school is chosen by the CALLER (`api/stock_signature_pending.php:43-48`), the file contains no authentication of any kind, and the identify arm answers with one entry per enrolled person carrying `user_id`, `name`, `class` and the raw templates. A template cannot be reissued. | `api/stock_signature_pending.php:129-141`, `api/stock_signature_pending.php:160` |
| `api/update_sync_status.php` (E46) | Marks users as synced for any school. | `api/update_sync_status.php:10` |

`get_logs.php` is also unauthenticated, but it is not routed (§1).

### 3.1 The switch: `SCHOOL_API_V1_OPEN_ENDPOINTS`

Declared in `module.json`. It defaults to `allow`, which is the legacy's posture.

| Value | What changes | What breaks |
|---|---|---|
| `allow` (default) | Nothing. Every endpoint above is open. | Nothing breaks. The exposure above remains. |
| `reads` | No longer differs from `allow`: the template and day-log reads are bearer reads at every level (§3.2). The class list and every write stay open. |
| `all` | Every endpoint above needs a bearer token. | Every attendance scanner, enrolment, arrival and sync write in the school stops, because the desktop gateway and the school-PC endpoints hold no token. Their own answer shape is lost too: the `401` is the legacy's `json_error` envelope, not the device's `{status: "error"}`. Their queue behaviour on a 401 is not verified (§8). |

Any other value is treated as `all`. A typo closes the endpoints; it does not open them (`LegacyGuard::openEndpoint`). `OpenPolicyTest` tests each level and the typo case.

The switch never adds auth to a token-less device: there is no device credential in the legacy protocol, so there is nothing to validate it against. Provisioning one is a change to the gateway, which is outside this module.

### 3.2 Two reads the switch does NOT govern

The switch above decides the device endpoints that carry no data a school would call sensitive. Two of them carry children's data, and for those the port refuses the anonymous caller at every level, `allow` included:

| Endpoint | Legacy gate | Port rule | Why stricter |
|---|---|---|---|
| `api/stock_signature_pending.php` (E34) | none. The school id is read from `$_REQUEST` and checked for presence only (`api/stock_signature_pending.php:43-48`). The reply carries every enrolled template (`api/stock_signature_pending.php:129-141`, `:160`). | Bearer token, role `admin`, and the token's `sub` MUST equal the `school_id` asked for. 401 without a token, 403 otherwise. | A school id is not a secret. The legacy's own header says the PC "identifies itself by school_id" (`api/stock_signature_pending.php:8-9`), which is an identifier, not a credential. |
| `api/api.php` action `get_students` (E02) | none. Returns `left_thumb` and `right_thumb` of every enrolled student of the school (`api/api.php:29-48`). | Bearer token, role `admin`, `sub` = `school_id`. Same rule as E34. | Biometric templates of children. |
| `api/api.php` action `get_teachers_staff` (E02) | none. Returns `left_thumb` and `right_thumb` of the staff roster (`api/api.php:92-108`). | Bearer token, role `admin`, `sub` = `school_id`. Same rule as E34. | Biometric templates of staff. |
| `api/get_students.php` (E20, `scanLog`) | none. The query selects the day's attendance rows across the database, with no school predicate (`api/get_students.php:31-47`). | Bearer token, role `admin` or `receptionist`, `sub` = `school_id`. 401 / 403 as above. | The answer is every child's attendance row for the day, across every school in the database. |

`DeviceReadAccess::forStaff()` is the rule; `DeviceService::stockPending()` and `DeviceService::scanLog()` call it after `LegacyGuard::requireAuth()`. Admin, accountant and receptionist tokens carry the school id as `sub` (`AdminService::adminSchool()`), so the school binding is a property of the token, not a second lookup.

**The lockout this causes.** The school-PC gateway holds no token today (§3). Until the gateway is provisioned with a token whose `sub` is the school id and whose role is `admin` (stock) or `admin`/`receptionist` (day log), the stock poll and the day-log poll answer 401 and the stock signatures and the attendance sync stop. That is a visible failure, which is intended. Do not deploy this without the gateway change. Verifying the gateway's behaviour is outside this module (§8).

`SCHOOL_API_V1_OPEN_ENDPOINTS` still governs the device WRITES and the class list in §3. It no longer governs any endpoint that answers templates or the day log, so `reads` now closes NOTHING: `reads` and `allow` behave identically in this build. The level is kept so existing `.env` files still parse; `all` and the typo rule are unchanged.
## 4. Wire-format behaviour reproduced on purpose, and the deviations

### 4.1 Reproduced on purpose

These look like bugs. They are the contract, and a deployed client parses them.

- **`api/api.php` rows carry both positional and named keys.** `fetchAll()` with PDO's default fetch mode puts each column under its index and its name. The port does the same (`DeviceService::dispatch`). See `api/api.php:15-25` and `api/api.php:29-54`. A client that reads by name works, and one that reads the index works too.
- **Refused scans are HTTP 200.** `api/save_attendance.php:247` answers `status: "success"` with `inserted: false`, so the device's offline queue drops the scan instead of retrying it forever. The port keeps that.
- **Form, not JSON.** `save_attendance.php` reads `$_POST`. A JSON body leaves `$_POST` empty, and the legacy answers `400 "Missing required fields"`. `LegacyCall::form()` reproduces that. A phone that sends JSON to this endpoint gets the same 400 it gets today.
- **Errors are 200 with `status: "error"`** on `get_classes.php`, `get_students.php`, `get_teachers.php`, `get_staff.php` and the `api.php` actions. The status code is not the signal; the body is.
- **Three error envelopes.** The `json_error()` envelope `{error, message, code}` (`api/_bootstrap.php:61-67`) is used by the bearer endpoints. The attendance and gateway endpoints use `{status, message}`. The session and privacy endpoints use `{success, error}`. A client parses whichever one its endpoint uses.
- **The sign-in message has no full stop.** `api_login.php:150-152` answers `Identifiants invalides`. The parent login says `Email ou mot de passe incorrect.` with a full stop, and the two are kept as they are.
- **Typographic apostrophes.** Some legacy messages use `’` (U+2019) and some use `'`. Each message is reproduced byte for byte. `LegacyClaimsTest::every_message_the_port_sends_exists_verbatim_in_the_legacy` checks every message the services send against the legacy source.
- **Bearer grammar.** `LegacyCall::bearerToken()` copies `api/_bootstrap.php:200`. The kernel's `Request::bearerToken()` accepts a different grammar, so it is not used.
- **PHP truthiness.** `api/save_arrival.php:13-16` tests `!$school_id`, so a school id of `"0"` is refused. `LegacyCall::empty()` reproduces PHP's `empty()`.
- **The token.** Every token the legacy minted verifies here, and the reverse (`LegacyJwtTest::the_port_mints_the_same_bytes_as_the_legacy_algorithm`). Phones signed in before cutover stay signed in after it, **provided `SCHOOL_API_V1_JWT_SECRET` is the secret the legacy signed with** (§11).
- **Ownership quirks.** An unrecognised role falls through to read access, as `api/student/_student_repo.php:77-129` does. Kept, and recorded as a finding (§9).

### 4.2 Deviations

Each deviation is deliberate, and each is tested or named by a test.

- **D-01 Kernel envelope absent.** Responses use the legacy envelopes. The kernel's own error envelope is not emitted.
- **D-02 Wrong method on PUT, PATCH, DELETE: 404.** Every entry is declared at GET and POST, so the controller produces the legacy's 405 for those two. Other methods reach the kernel, which answers 404 (`ROUTE_METHOD_NOT_ALLOWED` is off). The legacy answers 405 for those too. The kernel has no catch-all method, so this is the closest the route table can get.
- **D-03 OPTIONS and CORS not reproduced.** The legacy answers preflight with empty 200 or 204 and sends `Access-Control-Allow-*`. Native clients do not send preflight, and the desktop gateway is not a browser. CORS belongs to `plugins/SecurityFilters`, not to this module. A browser caller of these endpoints fails.
- **D-04 JSON escaping differs.** The kernel encodes with `JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE`. Some legacy files escape `/` and non-ASCII. The decoded value is identical. `WireFormatTest` asserts the kernel's bytes.
- **D-05 Headers differ.** The legacy sets `Content-Type: application/json; charset=utf-8` in some files and `application/json` in others. The kernel sets `application/json`.
- **D-06 A sibling refusal is a 400, not a stored row.** `AttendanceScanIntake` maps the sibling's refusal to `LegacyRefusal`, and `save_attendance` answers 400 `{status: "error", message}`. The sibling refuses a timestamp outside its window (`ScanWindow`), which the legacy stored without complaint. The device keeps the scan. Whether the device's queue retries a 400 is not verified (§8).
- **D-07 Database error text replaced.** The legacy appends the database exception to its messages (`"SQL Error (Classes): " . $e->getMessage()`). The port keeps the legacy's prefix and sends the generic `Erreur interne du serveur.` in place of the exception text. The check in `LegacyClaimsTest` verifies the prefix and names this substitution.
- **D-08 `get_staff_details` never returns the PIN.** The only branch that reads `pass` is the session branch, which is not ported (§2.1).
- **D-09 Per-count failures in the dashboard.** `api/admin/dashboard.php:24-26` answers 0 when one count fails. An adapter must do the same. If one count throws, the whole dashboard answers 500.
- **D-10 `api.php` `mark_synced` with a non-array `user_ids`.** The legacy hits an uncaught `TypeError` and answers a fatal HTML 500. The port answers `{error: "Missing data for sync update"}` with 200.
- **D-11 Clock.** The presence chart, the upcoming-events window, the delay "future date" check and the weekly default read the server clock through PHP's `new DateTimeImmutable()`, not the injected `ClockPort`. Token expiry does use `ClockPort`. A test that wants to pin the week must pin the machine's clock. This is a limitation (§6).
- **D-12 Host header in URLs.** Photo and logo URLs are built from the `Host` header, as the legacy builds them (`api/student/_student_repo.php:34-38`). A client chooses the host, so it chooses the URL it is handed. Reproduced and recorded as a finding (§9).

- **D-13 A teacher reads no student (STRICTER than the legacy).** `api/student/_student_repo.php:73-75` grants `teacher` and `super_admin` read access by uniqid. This port keeps `super_admin` and refuses `teacher`. A teacher's legitimate scope is their own classes, and the legacy's web session scopes a teacher by `$_SESSION['teacher_id']` (`login_setups.php:389`). No port this module holds maps a teacher to a class, so the only answer this module could give is "any student", which is the legacy's wide-open read. Restoring a scoped teacher read needs a class-teacher port; until then a teacher token gets 403 on every student endpoint (`bus_scan`, `attendance`, `bulletins`, `feed`, `performance`, `profile`, `receipts`). Lockout: a teacher app that reads a student record through these endpoints stops working. The test `a_teacher_does_not_read_every_student` records the premise change.
- **D-14 An unnamed or empty role reads no student (STRICTER than the legacy).** The legacy falls through to read access for any role it does not name (`api/student/_student_repo.php:73-75`). The port refuses it. A token with no role claim is refused for the same reason.
- **D-15 `get_teachers_staff` with no `school_id` is refused, not answered.** The legacy answers `{"error": "school_id required"}` (`api/api.php:95-97`). The port requires an admin token of the school first, and an empty school id is never that school, so the caller gets 403. The legacy's message is no longer reachable from any caller.

### 4.3 Writes that the legacy did on a READ, and the port does not

- `api/student/delay_request.php` runs `ALTER TABLE payment_delay MODIFY` on every request. The port does not run DDL. A table migration must own that change.
- `api/student/_student_repo.php:537-562` (`student_delay`) and the delays list update stale delays to `expired` inside a GET. The port does not. The owning module must sweep them.
- `api/notifications/register.php` and `list.php` run `ALTER TABLE` and `CREATE TABLE IF NOT EXISTS` on request. The port does not.
- `api/services/AdminNotifier.php` (called from the admin dashboard) creates its tables on request. The port does not.

Each is a schema concern for the owning module. None of them is reproduced here, because this module issues no SQL.

## 5. The ports, the unwired defaults, and what a project must write

Every narrow port has an `Unwired*` default under `Infrastructure/Defaults/`, bound by `Provider` only where nothing is bound first (`has()`). A project that writes an adapter binds it before the Provider runs, and the default is never used.

**The rule for a default:** a READ answers the value the legacy computes over an empty database. A WRITE throws `LegacyUnavailable`, and the service answers the endpoint's own legacy failure envelope (for example `server_error`, or `Erreur interne du serveur.`). A write that did not happen is never reported as one that did. `UnwiredDefaultsTest` checks each default.

| Port | Unwired read answers | Unwired write |
|---|---|---|
| `LegacyAccounts` | `null`: every sign-in is refused with the legacy's 401 | throws (token store) |
| `FamilyNotifications` | empty history | throws (mark seen) |
| `FamilyRecords` | `Absent` today, zero counts, seven absent days, ten `unpaid` months | throws (delay request) |
| `SchoolRecords` | the legacy's default rates 2800 CDF and 3700 UGX, `active` privacy, zero counts | none |
| `AdminRecords` | empty history, empty calendar | throws |
| `DeviceRecords` | empty roster and log | throws |
| `StockSignatures` | nothing pending, unknown request | throws (verdict) |
| `BusRecords` | every child `NOT_ENROLLED` | none |
| `ScanIntake` | none | throws, so the device keeps the scan |
| `SchoolStatusGate` | `null`: no school resolved, so nothing is enforced | none |

Two defaults need a closer look before a deployment relies on them:

- **`SchoolStatusGate` is permissive, and that is a security decision.** A suspended school's tokens keep working until an adapter is bound. The legacy's own rule is permissive for a school it cannot resolve (`school_status_vocab.php:90-95`), and this port keeps it. The adapter the project must write reads the school row by the token's school, and the bearer endpoints then refuse a suspended school at once.
- **`BusRecords` is misleading.** A child who IS on the bus is reported `NOT_ENROLLED`. That is the legacy's empty-table answer, and it is the one a parent is least able to check. Replace it before a parent app depends on `bus_scan.php`.

The legacy's `monthTracker` answer repeats one rule that belongs to the fees module (the school year starts in September). It is repeated only so that the empty answer carries the legacy's year.

### 5.1 The adapter a project must write

`AttendanceScanIntake` is the one real adapter, and it binds only when `school.attendance` resolves (`Provider::register`). Every other port needs a project adapter. Each one is a class that implements the port interface, and the project binds it into the container before the Provider runs. Sketch, for `LegacyAccounts`:

```php
// projects/<name>/Infrastructure/PdoLegacyAccounts.php — a sketch, not run
final readonly class PdoLegacyAccounts implements LegacyAccounts
{
    public function __construct(private DatabasePort $db) {}

    public function familyAccount(string $familyId): ?array
    {
        return $this->db->queryOne(
            'SELECT family_id, status, parent_name, parent_email, school_id
               FROM families WHERE family_id = :id LIMIT 1',
            ['id' => $familyId],
        );
    }
    // authenticateAny, authenticateParent, clearDeviceToken, registerDeviceToken …
}
```

Every adapter must keep the legacy's shape on every row (§4), and must swallow a per-count failure exactly where the legacy does (D-09). The `has()` guard in `Provider` makes the bound adapter win.

## 6. Limitations

- **Dates from the server clock** (D-11). The presence chart, the upcoming window, the delay date check and the weekly default. Token expiry uses the injected clock.
- **The composite reads are not verified against live data.** The legacy's composite shapes are pinned by the tests against the fake, and the fake is written from the legacy's own code. The tests prove the port renders those shapes. They do not prove a real adapter computes the same numbers.
- **Attendance refusals.** The sibling refuses a timestamp outside its window, which the legacy stored (D-06).
- **One school per database.** `school_id` is accepted and ignored, as the brief requires. The legacy's `get_students.php` never filtered by it, and this port does not either (§3).
- **Session-only data is not served** (§2.1).
- **The PHP session is not read.** A client that holds a session cookie gets the no-session answer (`SessionEndpoints`).

## 7. The published contract and the module's surface

- **Routes:** 46 routed entry points, each at GET and POST: **92 route declarations** in `module.json`.
- **Contract:** `SchoolApiV1Contract` has one method, `catalogue()`, which reports the inventory. Nothing outside the module calls into it otherwise. The HTTP routes are the real surface.
- **Ports:** nine narrow ports and one adapter bound for `school.attendance`.
- **Storage:** none. No migration, no SQL, no `school_id` column, no `SchoolScope`. `GuardrailsTest` checks all four.
- **Requires:** `school.attendance`. Nothing else is declared, because nothing else is asked.
- **Config:** `SCHOOL_API_V1_JWT_SECRET` (required, no fallback) and `SCHOOL_API_V1_OPEN_ENDPOINTS` (default `allow`). `GuardrailsTest` checks that the Provider reads only these.

## 8. Kernel defect, and what was not verified

**The kernel defect.** `TransactionManager::commit()` decrements its depth before `db->commit()`. A throwing commit therefore leaves the depth at zero, and the next `rollback()` returns early without rolling back. **This module cannot reach it.** It opens no transaction and calls no `TransactionManager`. `GuardrailsTest::no_database_handle_is_named_or_used` checks that. Recorded here so that a future adapter that does reach it knows.

**What was not verified.** Each of these is a claim the tests do not make:

- No real phone or desktop gateway has run against this port. The wire format is verified against the legacy source, not against a client. That is the strongest statement available here, and it is weaker than a client test.
- The legacy has never been run. Its database was built by hand and there is no dump (`CLAUDE.md`). Every legacy claim is read from source.
- The queue behaviour of the gateway on a 401, a 400 (D-06) or a 500 is not known from source. The port's choices for those are the legacy's shapes, and the gateway's reaction is unverified.
- No sibling plugin was run. `AttendanceScanIntake` is tested against a stub of its contract, which proves the mapping and the refusal translation and nothing about the sibling's own rules.
- Concurrency: none. This module holds no state and writes nothing itself, so there is no race to test, but the adapters a project writes will have races the tests do not reach.
- No load or latency test.
- The falsifiability pass (§9) shows the suite catches the defects its mutants inject. It does not show that the suite catches the defects nobody thought to inject.

## 9. Falsifiability

Two passes were run with a runner that restores each file and checks its SHA-1, under a per-run watchdog. The final pass ran **49 mutants**: 48 CAUGHT, 1 red for a different test (M13), and 0 survivors. The tree was byte-identical afterwards.

- The first pass ran 50 mutants. It found 8 survivors and 2 invalid mutants, and the survivors each led to a test. M11 is only partly a real gap: `trim()` absorbs extra spaces, so the test that matters is the tab case, which now exists.
- The second pass is in the same runner's `falsifiability-results.json` (scratch, not shipped).
- **M13 red for another reason.** Making `user_id` come from the JSON body reds the form tests, but the test I had named for it (the JSON-body test) still passes, since the other fields are still missing. The defect is caught; the test named for it is not the one that catches it.
- **M29 and M04.** M04 was a no-op by construction and is removed. M29 had the wrong spacing in its search text and is fixed.

Mutants that were added to the tests after the first pass: the student-level school gate, the teacher gate, the tab bearer, the audience default, the parent presence name, and the upcoming-list clamp, plus the unwired defaults and the emitted-key check.

**Found by the falsifiability work, not by the first review:** the `feeType` key was spelled `feedType` in a fake and in an expectation. A fake that shares a spelling cannot catch it. `LegacyClaimsTest::every_key_the_services_emit_is_a_name_the_legacy_uses` now checks every emitted key against the legacy text.

## 10. Defects found in this port's own work

- Stale citations: five student-repository citations were wrong. Corrected, and the registry now proves each one.
- `LegacyReply::error` had its arguments in the wrong order against its callers. Found by the first smoke run through the container.
- `LegacyGuard` passed the status to `LegacyReply::json` in the wrong position. Found by the wire suite.
- `LegacyGuard` passed the status to `LegacyReply::json` in the wrong position in two places. The suite reported a TypeError at the first, so it was found on the first run.
- Several test helpers used `+` where `array_merge` was needed, so overrides were silently ignored. Found when the suspended-school test returned 200.
- `feeType` / `feedType` (above).

## 11. Secrets

- **`api/_bootstrap.php` (line 46)** declares a fallback JWT secret for when `ELIMU_JWT_SECRET` is unset. That value is committed in the repository. **Flag for rotation:** if production leaves the variable unset, every token it has ever issued can be forged by anyone who has read the repository. The value is not repeated here.
- **The staff PIN** (`staff.pass`) is stored in clear, and `api/get_staff_details.php` returns it to any session holder. Not ported (§2.1), but the stored value is the thing to rotate or hash.
- **`api/services/firebase_credentials.php`** has a direct-access guard and loads its key from an environment variable or a file outside the web root, so it is not exposed. It is listed so that nobody mistakes it for an open secret.

No secret value is written in this module.
