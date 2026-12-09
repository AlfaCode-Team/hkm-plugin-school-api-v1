# Changelog

## [0.1.0] — 2026-12-09
### Added

- The port of the legacy `/api/**` surface: 46 routed entry points, each declared at GET and POST in `module.json` and generated from `Application/Support/EndpointCatalogue.php`.
- `SchoolApiV1Contract::catalogue()`, the published inventory.
- The legacy token algorithm (`Domain/Session/LegacyJwt.php`), so tokens minted by the legacy verify here, and the reverse.
- The open-endpoint switch `SCHOOL_API_V1_OPEN_ENDPOINTS` (`allow` default, `reads`, `all`).
- Nine narrow ports, each with an `Unwired*` default, and one real adapter, `AttendanceScanIntake`, over `school.attendance`.
- Test suites: `WireFormatTest` (one exact-body test per endpoint), `LegacyClaimsTest` (citations and frozen strings checked against the legacy source), `GuardrailsTest`, `ContractWiringTest`, `OpenPolicyTest`, `AuthFlowTest`, `UnwiredDefaultsTest`, and unit tests for the pure rules.

### Changed — behaviour that differs from the legacy, deliberately

- A wrong method on PUT, PATCH or DELETE answers 404 (the kernel's), not the legacy's 405. GET and POST answer the legacy's 405 from the controller.
- A `CORS` preflight (OPTIONS) answers 404, and the `Access-Control-*` headers are not sent.
- A scan the sibling refuses (for example a timestamp outside its window) answers 400 `{status: "error"}`. The legacy stored it.
- The database's own error text is replaced by the generic `Erreur interne du serveur.`. The legacy's prefix is kept.
- A write with no adapter answers the endpoint's own failure envelope, not success.
- The `school_id` parameter is accepted and ignored.
- `get_staff_details` does not return the staff PIN. Its session branch is not ported.

### Not reproduced

- The session-only data branches of ten endpoints (`getClasses`, `get_archives_data`, `get_staff`, `get_staff_details`, `get_student_reintegration_data`, `get_teachers`, `otherPayment`, `reset_staff_password`, `school_privacy`, `verify_admin_pin`). A bearer client receives the legacy's no-session answer.
- `api/get_logs.php`, a static HTML fragment with no server logic.
- Schema changes made on read (`ALTER TABLE` in `delay_request`, the notifications endpoints and the admin notifier). A migration owns them.
- The `expired` sweep the legacy runs inside a GET on payment delays.
- JSON escaping byte-for-byte (the decoded values are identical).

### Known limitations

- Unwired defaults answer the legacy's empty-database values, which means a parent app shows "absent" and "not enrolled" where a real answer exists. `BusRecords` is the most misleading (`docs/PORT.md` §5).
- `SchoolStatusGate` is permissive until an adapter is bound: a suspended school's tokens keep working.
- `SCHOOL_API_V1_OPEN_ENDPOINTS=allow` (the default) leaves ten unauthenticated endpoints open, including the one that returns every enrolled fingerprint template of a school.
- Date-dependent answers read the server clock, not the injected `ClockPort`.
- The legacy's fallback JWT secret is committed in its source. If production leaves the variable unset, its tokens can be forged.

### Verification

- 267 tests, 3237 assertions, green.
- `WireFormatTest`: 120 tests, one per endpoint and per branch.
- Falsifiability: 49 mutants, 48 caught, 1 red for another reason, 0 survivors. The tree was byte-identical afterwards.
- Verified against the legacy **source**, not against a phone or a live database.
