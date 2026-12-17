# Production Security Configuration

This application is an API backend for a React SPA using Sanctum's cookie-based
(stateful) authentication. Local development intentionally runs over plain HTTP
with debug enabled. Production must be configured differently.

Use placeholders such as `https://api.example.com` and `https://app.example.com`
below only as examples. Replace them with the real deployment domains.

## Required production environment

| Variable | Required value | Why |
| --- | --- | --- |
| `APP_ENV` | `production` | Enables production safety checks and disables local-only behaviour. |
| `APP_DEBUG` | `false` | Prevents stack traces, SQL fragments, file paths and exception messages from reaching API clients. |
| `APP_URL` | `https://<api-domain>` | Used for signed URLs and absolute links. Must be HTTPS. |
| `FRONTEND_URL` | `https://<spa-domain>` | Used for password reset and email verification links. |
| `SESSION_ENCRYPT` | `true` | Encrypts session payloads. |
| `SESSION_SECURE_COOKIE` | `true` | Session cookies are only sent over HTTPS. |
| `SESSION_HTTP_ONLY` | `true` | Prevents JavaScript from reading the session cookie. |
| `SESSION_SAME_SITE` | `lax` or `strict` | Appropriate cross-site protection. `none` requires a secure cookie. |
| `SESSION_DOMAIN` | deployment-specific | Must match the domain architecture that receives the session cookie. |
| `SANCTUM_STATEFUL_DOMAINS` | explicit SPA host(s) | Never wildcard. Must not contain `localhost` in production. |
| `CORS_ALLOWED_ORIGINS` | explicit SPA origin(s) over HTTPS | Never wildcard. Must not contain local development origins in production. |

Also ensure:

- TLS terminates before the application or the application is served over HTTPS.
- `APP_KEY` is set and stored as a secret (never committed).
- `LOG_LEVEL` is appropriate (`warning` or `error` for production) and logs are
  not publicly readable.
- Mail credentials, database credentials and third-party API keys are injected
  by the deployment platform, not committed to the repository.
- Cookies are issued for the exact deployment domain, not a parent domain that
  would expose them to unrelated subdomains.

## Email verification

New registrations receive a signed verification link. The link opens the SPA,
which calls the authenticated verification endpoint. The default mail transport
in `.env.example` is `log`, so verification emails are written to the Laravel
log rather than delivered. Configure a real mail transport (for example SMTP or
a transactional email provider) before relying on verification emails in
production.

## Scheduler (meeting reminders)

`routes/console.php` schedules `meetings:send-reminders --minutes=60` every
five minutes with `withoutOverlapping()`. In-app meeting reminders are only
created when the scheduler runs, so production needs a cron entry:

```cron
* * * * * cd /path/to/nexus-platform-api && php artisan schedule:run >> /dev/null 2>&1
```

`withoutOverlapping()` stores a lock in the configured cache store, so
`CACHE_STORE` must point at shared, persistent storage (the default is the
`database` store; the cache table migration must be applied). A per-minute cron
is still required even though the task itself runs every five minutes.

## Queue workers

No application job, listener or notification currently implements
`ShouldQueue`, so verification and reminder emails are sent synchronously and a
queue worker is not required for the current feature set. `QUEUE_CONNECTION`
defaults to `database`; if queued work is introduced later, also run:

```bash
php artisan queue:work --tries=3
```

under a process supervisor (systemd, Supervisor, or the platform's worker
process type), and apply the jobs-table migration. Keep in mind that synchronous
mail makes registration latency depend on the mail provider.

## Storage and backups

Uploaded documents are written to the private `local` disk
(`storage/app/private`) by `DocumentController`, independently of
`FILESYSTEM_DISK`. Downloads are streamed through an authenticated,
authorised controller action, so `php artisan storage:link` is not required
for documents.

Requirements:

- The PHP process must be able to write to `storage/` and `bootstrap/cache/`.
- `storage/app/private` holds user documents that cannot be regenerated. Back
  it up together with the database, and verify restores periodically.
- Back up the database (including `sessions`, `cache`, `jobs`, wallet, escrow
  and ledger tables) and keep backups encrypted and access-controlled.
- Store `.env`-equivalent secrets in the platform's secret manager, not in the
  repository or a world-readable file on the server.
- If documents should live in object storage, change the disk used by the
  document controller deliberately; setting `FILESYSTEM_DISK=s3` alone does not
  move existing uploads.

## Production safety checks

Run the deployment check before starting or releasing the application:

```bash
php artisan security:check
```

The command exits non-zero when `APP_ENV=production` and a required setting is
unsafe. In non-production environments it reports that checks are advisory and
exits successfully.

At runtime, API requests are also refused with HTTP 503 when a fatal
misconfiguration such as `APP_DEBUG=true` is detected in production. Artisan
maintenance and migration commands are not affected by this runtime guard.

## Exception handling

- Expected errors (validation, authentication, authorization, throttling, not
  found) keep their normal status codes and API response shape.
- Unexpected server errors return a generic message plus a correlation ID in
  `meta.request_id` and the `X-Request-Id` header.
- Exception details are only returned when both `APP_DEBUG=true` and
  `APP_ENV=local`; any other combination is treated as production-safe.
- Server-side logs still record the exception class, message, method and path,
  keyed by the same correlation ID, without logging request bodies or secrets.

## Deployment sequence notes

1. Set the production environment variables above.
2. Install dependencies without dev packages:
   `composer install --no-dev --optimize-autoloader`.
3. Run `php artisan config:cache` (after setting a valid `APP_KEY`). Repeat this
   step whenever environment values change; cached configuration ignores later
   `.env` edits. Use `php artisan config:clear` while debugging.
4. Run `php artisan migrate --force` if migrations are pending.
5. Run `php artisan security:check` and stop the release if it exits non-zero.
6. Ensure the scheduler cron entry is installed and, if queued work exists,
   that queue workers are running.
7. Start or reload the application and verify `/api/v1/health`.

Do not run `php artisan migrate:fresh`, `db:wipe` or seeders in production.
