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
2. Run `php artisan config:cache` (after setting a valid `APP_KEY`).
3. Run `php artisan migrate --force` if migrations are pending.
4. Run `php artisan security:check`.
5. Start/reload the application.

Do not run `php artisan migrate:fresh`, `db:wipe` or seeders in production.
