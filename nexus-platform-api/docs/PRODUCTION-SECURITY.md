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
| `APP_KEY` | valid 32-byte key | Required for encryption, signed URLs and secure sessions. Generate with `php artisan key:generate`; store as a secret. |
| `APP_URL` | `https://<api-host>` | Used for signed URLs and absolute links. Must be HTTPS. |
| `FRONTEND_URL` | `https://<spa-host>` | Used for password reset and email verification links. Must be HTTPS and non-local. |
| `DB_CONNECTION` | `mysql` | The application is deployed against MySQL. |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Wasmer managed MySQL values | Use the values injected by the managed database. On Wasmer, `DB_NAME` is mapped to Laravel's `DB_DATABASE` when `DB_DATABASE` is not set; never invent or copy credentials from another app. |
| `SESSION_ENCRYPT` | `true` | Encrypts session payloads. |
| `SESSION_SECURE_COOKIE` | `true` | Session cookies are only sent over HTTPS. |
| `SESSION_HTTP_ONLY` | `true` | Prevents JavaScript from reading the session cookie. |
| `SESSION_SAME_SITE` | `lax` or `strict` | Appropriate same-site protection. Do not use `none` as a workaround for unrelated domains. |
| `SESSION_DOMAIN` | deployment-specific | Set to the shared controlled parent domain (for example `.example.com`) when the SPA and API are separate subdomains under it; leave unset for a same-origin proxy. Never target an unrelated public suffix such as `.vercel.app` or `.wasmer.app`. |
| `SANCTUM_STATEFUL_DOMAINS` | explicit SPA host(s) | Host names (without scheme) of the SPA that calls the API. Never wildcard. Must not contain `localhost` in production. |
| `CORS_ALLOWED_ORIGINS` | explicit SPA origin(s) over HTTPS | Never wildcard. Must not contain local development origins in production. |
| `LOG_LEVEL` | `warning` or `error` | Avoid debug-level logging in production. |

Also ensure:

- TLS terminates before the application or the application is served over HTTPS.
- `APP_KEY` is set and stored as a secret (never committed).
- `LOG_LEVEL` is appropriate (`warning` or `error` for production) and logs are
  not publicly readable.
- Mail credentials, database credentials and third-party API keys are injected
  by the deployment platform, not committed to the repository.
- Cookies are scoped to the narrowest controlled deployment domain. If the SPA
  and API use separate subdomains, the shared parent cookie domain exposes the
  cookies to every host under that parent, so do not place unrelated or
  untrusted applications under the same parent domain.

## Deployment architecture: Vercel SPA + Wasmer API

Sanctum's cookie-based SPA authentication requires the SPA and API to be
same-site. Browsers treat unrelated `*.vercel.app` and `*.wasmer.app` origins
as different sites, which breaks the readable `XSRF-TOKEN` cookie and blocks
or partitions the session cookie. Do not solve this with `SESSION_SAME_SITE=none`
or wildcard origins.

Use one of these supported topologies:

1. **Shared parent custom domain (recommended):** serve the Vercel frontend at
   `https://app.example.com` and the Wasmer API at `https://api.example.com`.
   Configure `VITE_API_URL=https://api.example.com`, `APP_URL=https://api.example.com`,
   `FRONTEND_URL=https://app.example.com`,
   `SANCTUM_STATEFUL_DOMAINS=app.example.com`,
   `CORS_ALLOWED_ORIGINS=https://app.example.com`,
   `SESSION_DOMAIN=.example.com`, `SESSION_SAME_SITE=lax`, and the secure
   session cookie settings above.
2. **Same-origin proxy:** expose the API under the same frontend origin with a
   reverse proxy that forwards `/api/:path*` and `/sanctum/csrf-cookie` to the
   Wasmer API (for example a Vercel external rewrite configured with the real
   API URL). Then set `SESSION_DOMAIN` unset,
   `SANCTUM_STATEFUL_DOMAINS=<frontend-host>`, `CORS_ALLOWED_ORIGINS=https://<frontend-host>`,
   and `VITE_API_URL=https://<frontend-host>`. The proxy must not cache API or
   CSRF routes, must preserve the browser `Origin`/`Referer` headers so Sanctum
   recognizes the stateful frontend, and must support document uploads up to
   10 MB multipart bodies (the app's document limit) as well as streamed
   downloads. The committed `vercel.json` intentionally contains only the SPA
   rewrite; add any proxy rule in the deployment configuration with the real
   API destination, never a placeholder or localhost.

### Wasmer API configuration

- Wasmer Root Directory: `nexus-platform-api`.
- `Anybuild` lives in `nexus-platform-api/Anybuild`, runs
  `copy(..., ignore=..., gitignore=True)`, uses `php_build()` and
  `php_serve()`, installs locked runtime dependencies only with
  `composer install --no-dev --optimize-autoloader`, serves
  `php -S 0.0.0.0:$PORT -t public`, and creates writable
  `storage/`/`bootstrap/cache` directories in `prepare`.
- Do not run migrations in `prepare`, `after_deploy`, or during image creation.
  Apply pending migrations manually after the managed MySQL database is attached
  and production environment variables are set.
- The build does not run `config:cache` at image build time because Wasmer
  injects production variables at serve time. If you manually run
  `php artisan config:cache` on a persistent host, re-run it whenever production
  environment variables change.
- Local `.env*` files, logs, SQLite files, compiled views/caches and Composer
  credentials are excluded from the deployment artifact. Keep production values
  in Wasmer app secrets/environment variables, not in the repository.
- Attach Wasmer managed MySQL and use its injected `DB_NAME`, `DB_HOST`,
  `DB_PORT`, `DB_USERNAME` and `DB_PASSWORD` values. No application migration or
  seeder runs automatically during deployment.
- Do not use the demo seeders (`DatabaseSeeder`, `DemoUserSeeder`,
  `DemoMessagingSeeder`) to create production accounts.

### Vercel frontend configuration

- Vercel Root Directory: `nexus-platform-frontend`.
- Framework preset Vite, build command `npm run build`, output directory `dist`;
  the catch-all rewrite in `vercel.json` serves `index.html` for `/login`,
  `/register`, dashboards and other SPA routes.
- Set `VITE_API_URL` to the public HTTPS API origin (topology 1) or the
  frontend origin when using the same-origin proxy (topology 2). Production
  builds reject missing, malformed and loopback values; never set it to
  `localhost`.
- Ensure the Wasmer API's `SANCTUM_STATEFUL_DOMAINS`, `CORS_ALLOWED_ORIGINS` and
  `FRONTEND_URL` match the deployed SPA host/origin.

### Database and migrations

- The application defaults to `mysql`; test runs override it to in-memory SQLite
  in `phpunit.xml`.
- After creating the Wasmer managed MySQL database and setting production env,
  run the additive migrations once from an environment that can reach the
  database, then verify `GET /api/v1/health` reports `database: ok`.
- Never run `migrate:fresh`, `db:wipe`, `migrate:reset`, or seeders in
  production.
- Database-backed sessions, cache, queue batch/failed records and scheduler
  locks need the standard Laravel migrations applied. Keep `CACHE_STORE=database`
  (or another shared cache) so the scheduler's `withoutOverlapping()` lock is
  shared across instances.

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
