# Phase 1 baseline

Recorded before changing the database connection or application structure.

## Runtime

- Laravel Framework: 13.44.1
- PHP: 8.3.30
- Composer: 2.9.4
- MySQL: 8.4.3 (Laragon)
- Database: `nexus_platform` (exists, 0 application tables before migration)
- Git baseline: backend `main` at `485085d`, implementation branch `development`

## Database configuration before the switch

| Setting | Value |
| --- | --- |
| `DB_CONNECTION` | `sqlite` |
| `DB_HOST` | not set |
| `DB_PORT` | not set |
| `DB_DATABASE` | not set |
| `DB_USERNAME` | not set |
| `DB_PASSWORD` | not set |
| `SESSION_DRIVER` | `database` |
| `SESSION_DOMAIN` | `null` |
| `APP_ENV` | `local` |
| `APP_DEBUG` | `true` |

The existing SQLite database remains untouched at `database/database.sqlite`.

## Migration status before the switch (SQLite)

| Migration | Batch | Status |
| --- | --- | --- |
| `0001_01_01_000000_create_users_table` | 1 | Ran |
| `0001_01_01_000001_create_cache_table` | 1 | Ran |
| `0001_01_01_000002_create_jobs_table` | 1 | Ran |

## Route baseline

Only `GET|HEAD /` was registered (plus the framework health endpoint `/up`).

## MySQL verification

- Server reachable as the local Laragon MySQL instance.
- `SELECT VERSION()` returned `8.4.3`.
- `nexus_platform` existed.
- `nexus_platform` contained 0 tables.
- No database was dropped, reset, or modified during verification.

## Package compatibility check

- `laravel/sanctum` 4.5 supports PHP `^8.2` and `illuminate/* ^12.0|^13.0`.
- `laravel/boost` 2.10 supports PHP `^8.2` and `illuminate/* ^11.45.3|^12.41.1|^13.0`.

## State after Phase 1

| Item | Value |
| --- | --- |
| Database connection | MySQL `nexus_platform` |
| Migrations | Default Laravel tables plus `personal_access_tokens` |
| API routes | `GET /api/v1`, `GET /api/v1/health` |
| SPA auth route | `GET /sanctum/csrf-cookie` |
| CORS | Credentialed, explicit origins from `CORS_ALLOWED_ORIGINS` |
| Rate limit | `60` requests per minute per user or IP |
| Tests | `php artisan test --compact` (9 passed) |
