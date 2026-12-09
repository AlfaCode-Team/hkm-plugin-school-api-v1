# hkm-plugin-school-api-v1

> Solves **`school.api_v1`** · namespace **`Plugins\SchoolApiV1\`** · on-demand GDA module
> Family: Elimu / school domain

A **frozen adapter** for the legacy Elimu `/api/**` surface: the endpoints the React Native app and the ElimuGateway desktop client call today. The wire format is the specification. Key names, value types, message bytes and status codes match the legacy, including where the legacy is wrong.

## Status

Ported: **46 routed entry points** (47 legacy PHP entry points; `api/get_logs.php` is a static fragment and is not served). The port answers each one in the legacy's shape.

What answers with real data depends on what the project binds:

- **One real adapter:** scan intake, via `school.attendance`.
- **Everything else** answers from the `Unwired*` defaults until a project writes its adapters. Reads answer what the legacy answers over an empty database. Writes fail loudly and are never reported as stored.

Read `docs/PORT.md` before deploying. §1 is the endpoint inventory. §3 lists the endpoints that need no authentication, and the switch that tightens them. §5 says what the defaults do.

## Requires

- `school.attendance`

## Configuration

| Variable | Required | Default | Meaning |
|---|---|---|---|
| `SCHOOL_API_V1_JWT_SECRET` | yes | — | The HS256 secret the legacy signed tokens with. Must match the legacy's, or every phone is signed out at cutover. |
| `SCHOOL_API_V1_OPEN_ENDPOINTS` | no | `allow` | `allow`, `reads` or `all`. Which unauthenticated endpoints require a bearer token. See `docs/PORT.md` §3.1. |

## Running the tests

```bash
/opt/homebrew/bin/php /Users/user/Documents/HKMCODE/PHP/vendor/bin/phpunit
```

Unit and integration suites. The integration suite needs the kernel beside it (`tests/bootstrap.php` loads it from a fixed path).

## Where it comes from

| | |
|---|---|
| Legacy source | `ElimuSystem/public/api/**` and `api_login.php` |
| Legacy tables | none written here; every table belongs to a sibling or a project adapter |

The port plan and the reconstructed domain model live in the ElimuSystem repository (`PORT-PLAN.md`), not public.

## Installing

```bash
hkm plugins enable SchoolApiV1 <project>
```
