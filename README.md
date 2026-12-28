# Nexus Platform

**Nexus Platform** is a full-stack business collaboration and deal platform that connects entrepreneurs with investors. It combines a Laravel REST API with a React single-page application covering discovery, profiles, messaging, document sharing, deal tracking, meeting scheduling, real-time WebRTC video rooms, and a simulated wallet/escrow/ledger subsystem.

> **Project status:** portfolio / demonstration build. The wallet, escrow and ledger features are simulations only and do not move real money. The platform is not deployed as part of this repository.

**Repository:** [ayeshaa007/nexus-business-collaboration-platform](https://github.com/ayeshaa007/nexus-business-collaboration-platform)

**Documentation PDF:** [`docs/Nexus-Platform-Documentation.pdf`](docs/Nexus-Platform-Documentation.pdf)

---

## Repository layout

This is a single monorepo with both applications preserved in their own directories:

```text
nexus-business-collaboration-platform/
|-- nexus-platform-api/          Laravel 13 API (PHP 8.3+)
|-- nexus-platform-frontend/     React 18 + Vite SPA
|-- docs/
|   `-- Nexus-Platform-Documentation.pdf
|-- .gitignore
`-- README.md
```

- `nexus-platform-api/` contains the versioned `/api/v1` backend, migrations, seeders, tests, and backend-specific documentation under `docs/`.
- `nexus-platform-frontend/` contains the React SPA, API client modules, components, pages, frontend tests, and Vercel configuration.

Dependencies (`vendor`, `node_modules`), build output (`dist`), local environment files, logs, caches, and local databases are intentionally excluded from Git.

---

## Architecture

```text
+---------------------------+        HTTPS + Sanctum SPA cookies / CSRF        +---------------------------+
| React 18 SPA (Vite)       | <---------------------------------------------> | Laravel 13 API (/api/v1)  |
| React Router, Tailwind    |                                                | Sanctum, policies,        |
| Feature pages/components  |                                                | services, rate limiters   |
+-------------+-------------+                                                +-------------+-------------+
              |                                                                            |
              | WebRTC media (peer-to-peer, DTLS-SRTP)                                     | Eloquent ORM
              | and HTTP polling for signalling/presence                                   |
              v                                                                            v
+---------------------------+                                                +---------------------------+
| Other browsers in room    |                                                | MySQL 8.x                 |
| (mesh topology)           |                                                | + private document store  |
+---------------------------+                                                +---------------------------+
```

**Key architectural points**

- **Backend:** Laravel 13 application using Sanctum cookie-based SPA authentication, role middleware, authorization policies, service classes for domain workflows, database transactions/row locks for financial consistency, and structured JSON responses.
- **Frontend:** React 18 SPA built with Vite and Tailwind CSS. All feature pages call the real API through a shared client that handles CSRF, credentials, throttling/backoff, and JSON error normalization.
- **Video rooms:** The API acts as the control plane (authorization, room lifecycle, presence, short-lived room tokens, STUN/TURN configuration, and SDP/ICE signalling relay). Audio, video, and screen-share media travel directly between browsers over WebRTC.
- **Simulated finance:** Wallets, escrows, transactions, and a double-entry ledger are persisted in the database and reconciled with a dedicated command. No external payment processor is integrated.

---

## Technology stack

| Layer | Technology |
|---|---|
| Backend runtime | PHP 8.3+, Laravel Framework 13 |
| Authentication | Laravel Sanctum 4 (cookie-based SPA sessions, CSRF) |
| Database | MySQL 8.x (SQLite in-memory for the default test suite) |
| Backend tooling | Composer, PHPUnit 12, Laravel Pint |
| Frontend | React 18, React Router 6, Vite 5 |
| Styling / UI | Tailwind CSS 3, Lucide React icons, react-hot-toast, date-fns |
| Frontend testing | Node.js built-in test runner (`node --test`) |
| Real-time media | Browser WebRTC, HTTP polling signalling, optional coturn-compatible TURN credentials |
| Deployment config | Vercel static SPA build (`nexus-platform-frontend/vercel.json`); Laravel API on Wasmer (`nexus-platform-api/Anybuild`) with Wasmer managed MySQL |

---

## Features

### Identity, profiles and discovery
- Public registration as **entrepreneur** or **investor** (administrator accounts cannot be self-registered).
- Login validates the selected role against the persisted account role; logout invalidates the session.
- Signed email-verification links and resend flow; email verification is required for write actions such as messaging, documents, deals, meetings, collaboration requests and wallet operations.
- Password reset via emailed token links that open the SPA.
- Role-specific entrepreneur and investor profiles, searchable user discovery, and role-scoped directory browsing.
- Admin-only read endpoint for listing users.

### Collaboration, messaging and notifications
- Collaboration requests between compatible roles (entrepreneur/investor), with accept, decline and cancel transitions.
- Direct conversations and persistent messages with per-recipient anti-abuse limits.
- Read/unread tracking and in-app notifications with mark-read and mark-all-read actions.
- Transactional notifications for collaboration requests, deals, escrows, documents and meetings.

### Document vault
- Private document upload (up to 10 MB, allow-listed document/image types) stored under `storage/app/private`.
- Per-user document count and storage quotas, with row locking around quota checks.
- Owner-controlled sharing with view or download permissions, optional expiry, and revocation.
- Authenticated, policy-checked document downloads streamed through the API.
- Soft deletes preserve audit history; activity log records upload, share, view, download, revoke and delete events.
- Frontend includes the document library and the Document Chamber overview.

### Deals
- Deal pipeline with an explicit server-enforced lifecycle:
  `proposed -> under_discussion -> due_diligence -> negotiation -> accepted -> closed`, with `rejected` and `closed` as terminal states.
- Deal creation between an entrepreneur and an investor, role-aware participant access, activity history, and document linking/unlinking.
- Financial terms are locked once accepted; active escrows block incompatible terminal transitions.

### Meetings and video rooms
- Schedule in-person, phone, virtual or other meetings with timezone-aware start/end times, agenda, participants and optional deal association.
- Invitation accept/decline flow, participant add/remove, cancellation, completion and activity log.
- Upcoming-meeting reminders generated by the Laravel scheduler (`meetings:send-reminders`).
- **Authenticated WebRTC rooms** for confirmed scheduled virtual meetings:
  - organizer starts/ends the room; accepted invitees can join inside the join window;
  - one-time room token (stored hashed, sent via `X-Meeting-Token`, kept only in component memory);
  - presence heartbeats, signal polling (SDP/ICE/media/screen state), deterministic offer negotiation, rejoin invalidation;
  - optional STUN/TURN configuration, including short-lived TURN REST credentials;
  - supports camera/microphone when available and allows joining without media.
- Video-call UI includes pre-join preview, participant tiles, mic/camera toggles, screen sharing (where supported), in-call status and organizer room end.

### Simulated wallet, escrow and ledger
- Multi-currency simulated wallets for **USD**, **EUR** and **GBP**.
- Simulated deposits, withdrawals, and wallet transaction history with filters and pagination.
- Escrow lifecycle for accepted deals:
  `pending -> funded -> release_requested -> released` (or `refunded` where allowed); unfunded escrows can be cancelled.
- Role separation: investor funds/releases/refunds; entrepreneur requests release; only deal participants can view/act.
- Idempotency keys for deposit, withdrawal, funding, release and refund operations.
- Atomic updates under row locks, integer minor-unit money handling, database constraints, and double-entry ledger records.
- Read-only consistency audit: `php artisan finance:reconcile` checks wallet balances, transactions, ledger entries and escrow state.

### Security, reliability and operations
- Sanctum stateful SPA auth with CSRF cookie handling and credentialed CORS allow-list.
- Server-side policies for deals, escrows, documents, meetings, conversations, collaboration requests, notifications and wallets.
- Dedicated named rate limiters for login, password reset, email verification, messaging, meeting invitations, room presence and signalling.
- Login uses a dummy bcrypt comparison for unknown emails to reduce account-enumeration timing differences; password reset responses do not reveal account existence.
- Production configuration guard (`security:check`) and runtime middleware that blocks API traffic when production is critically misconfigured.
- Sanitized API exception responses with correlation IDs; exception details are only exposed in explicit local debugging mode.
- Useful Artisan commands: `security:check`, `finance:reconcile`, `meetings:send-reminders`.

---

## User roles

| Role | How created | Main capabilities |
|---|---|---|
| **Entrepreneur** | Public registration or local seeder | Manage startup profile; discover investors; send/respond to collaboration requests; upload/share documents; create/manage deals; schedule meetings and join invited rooms; manage simulated wallet and escrow actions as beneficiary |
| **Investor** | Public registration or local seeder | Manage investor profile; discover entrepreneurs; send/respond to collaboration requests; share documents; create/manage deals; schedule meetings and join invited rooms; fund/release/refund escrows as funder; manage simulated wallet |
| **Admin** | Database/operations only (not publicly assignable) | Read-only user listing endpoint; role middleware/policies recognize admin where explicitly defined. Admin is not automatically a deal/escrow participant. |

---

## API overview

- **Base URL:** `/api/v1`
- **Response envelope:** `{ "success": bool, "message": string, "data": ..., "meta": ... }`
- **Session endpoints:** `GET /sanctum/csrf-cookie` (Laravel Sanctum) then `/api/v1/auth/*`
- **Health/info:** `GET /api/v1`, `GET /api/v1/health`

| Area | Main endpoints |
|---|---|
| Authentication | `POST /auth/register`, `POST /auth/login`, `POST /auth/logout`, `GET /auth/me`, `POST /auth/forgot-password`, `POST /auth/reset-password`, `GET /auth/email/verify/{id}/{hash}`, `POST /auth/email/verification-notification` |
| Profiles & users | `GET/PATCH /profile`, `GET /users`, `GET /users/{publicId}`, `GET /investors`, `GET /entrepreneurs` |
| Collaboration | `GET/POST /collaboration-requests`, `PATCH /collaboration-requests/{id}` |
| Messaging | `GET/POST /conversations`, `GET /conversations/{id}`, `PATCH /conversations/{id}/read`, `GET/POST /conversations/{id}/messages` |
| Notifications | `GET /notifications`, `PATCH /notifications/{id}/read`, `PATCH /notifications/read-all` |
| Documents | `GET/POST /documents`, `GET /documents/{id}`, `GET /documents/{id}/download`, `DELETE /documents/{id}`, share and activity endpoints |
| Deals | `GET/POST /deals`, `GET/PATCH /deals/{id}`, `PATCH /deals/{id}/status`, deal activity and document link/unlink endpoints |
| Meetings | `GET/POST /meetings`, `GET/PATCH /meetings/{id}`, cancel/complete, participants, activity, invitations |
| Video rooms | `GET /meetings/{id}/room`, `POST /meetings/{id}/room/start`, `POST /meetings/{id}/room/join`, `POST /meeting-rooms/{room}/heartbeat|leave|end`, `GET/POST /meeting-rooms/{room}/signals` |
| Wallet & escrow | `GET /wallet`, `GET /wallet/transactions`, `POST /wallet/deposits`, `POST /wallet/withdrawals`, `GET/POST /escrows`, `POST /escrows/{id}/fund|request-release|release|refund|cancel`, `POST /deals/{id}/escrow` |
| Admin | `GET /admin/users` (admin role required) |

All routes except health/info and public auth actions require `auth:sanctum`; many write actions additionally require `verified`. See [`nexus-platform-api/routes/api.php`](nexus-platform-api/routes/api.php) for the authoritative route list.

---

## Local setup

### Prerequisites
- PHP **8.3+** with required Laravel extensions
- Composer
- MySQL **8.x** (e.g. Laragon) or another Laravel-supported database
- Node.js **18+** and npm

### 1. Backend (Laravel API)

```powershell
cd nexus-platform-api
composer install
Copy-Item .env.example .env
php artisan key:generate
```

Create a MySQL database (default `.env.example` uses `nexus_platform` on `127.0.0.1:3306`) and adjust `DB_*` in `.env` as needed. Then:

```powershell
php artisan migrate
php artisan db:seed
php artisan serve
```

The API is available at `http://localhost:8000` and health can be checked at `http://localhost:8000/api/v1/health`.

Local seeding is environment-gated: `DatabaseSeeder` only creates the demo users and conversations when `APP_ENV=local`, and it does not overwrite existing accounts.

**Local demo accounts (seeded for local development only):**

| Role | Email | Password |
|---|---|---|
| Entrepreneur | `sarah@techwave.io` | `password123` |
| Investor | `michael@vcinnovate.com` | `password123` |

### 2. Frontend (React SPA)

```powershell
cd nexus-platform-frontend
npm install
Copy-Item .env.example .env.local
npm run dev
```

Open `http://localhost:5173`. The SPA reads `VITE_API_URL` from the Vite environment; `.env.example` sets it to `http://localhost:8000` for local development. The client refuses to start without `VITE_API_URL`.

To test the API from another hostname or port, set `VITE_API_URL` in `.env.local` and ensure the API's `CORS_ALLOWED_ORIGINS`, `SANCTUM_STATEFUL_DOMAINS`, and `FRONTEND_URL` match the SPA origin.

### 3. Tests and quality checks

Backend:

```powershell
cd nexus-platform-api
php artisan test
vendor/bin/pint --test
php artisan security:check
php artisan finance:reconcile
```

Frontend:

```powershell
cd nexus-platform-frontend
npm test
$env:VITE_API_URL = "https://api.example.com"; npm run build
```

Production builds reject a missing, malformed, or loopback/localhost `VITE_API_URL`. Replace `https://api.example.com` with the real deployed API origin. The test suite runs with an in-memory SQLite database by default; a MySQL test run and opt-in concurrency integration tests were also used during hardening (see the PDF documentation for verification details).

---

## Environment configuration

Never commit real `.env` files or secrets. Use `.env.example` files as templates and inject production values through the deployment platform's secret manager.

### Backend key variables (`nexus-platform-api/.env`)

| Variable | Purpose / production requirement |
|---|---|
| `APP_ENV`, `APP_DEBUG` | Use `production` and `false` in production; debug details are only exposed when `APP_ENV=local` and `APP_DEBUG=true`. |
| `APP_KEY` | Laravel encryption key; generate with `php artisan key:generate` and store as a secret in production. Validated as a 32-byte key. |
| `APP_URL` | Public API URL; must use `https://` in production. |
| `FRONTEND_URL` | Public SPA URL used in password-reset and email-verification links; must be HTTPS and non-local in production. |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Database connection; MySQL is the default. On Wasmer managed MySQL use the injected values; `DB_NAME` maps to `DB_DATABASE` when `DB_DATABASE` is unset, and managed MySQL TLS options are enabled automatically. |
| `SESSION_DRIVER`, `SESSION_ENCRYPT`, `SESSION_SECURE_COOKIE`, `SESSION_HTTP_ONLY`, `SESSION_SAME_SITE`, `SESSION_DOMAIN` | Database sessions by default; production must enable encryption, secure and HttpOnly cookies and an appropriate same-site value. Set `SESSION_DOMAIN` to the controlled shared parent domain only when SPA and API are separate subdomains; leave unset for a same-origin proxy. |
| `SANCTUM_STATEFUL_DOMAINS` | Explicit SPA host(s) allowed to use stateful Sanctum auth; no wildcard or localhost in production. |
| `CORS_ALLOWED_ORIGINS` | Explicit comma-separated SPA origin(s) over HTTPS; no wildcard or local origins in production. |
| `LOG_LEVEL` | Use `warning` or `error` in production; never `debug`. |
| `MAIL_*` | Default `MAIL_MAILER=log` writes verification/reset emails to logs; configure a real transport (SMTP/API) for production. |
| `CACHE_STORE`, `QUEUE_CONNECTION` | Defaults use database-backed cache/sessions and database queue config; scheduler locking requires shared cache. |
| `MEETING_*` | Join window, grace period, room token TTL, signal retention/limits, presence stale timeout, STUN/TURN URLs and TURN shared secret/TTL. |
| `MESSAGING_*`, `DOCUMENTS_*` | Per-recipient messaging limits and per-user document quota limits. |

See [`nexus-platform-api/.env.example`](nexus-platform-api/.env.example) and [`nexus-platform-api/docs/PRODUCTION-SECURITY.md`](nexus-platform-api/docs/PRODUCTION-SECURITY.md) for the complete reference.

### Frontend variable (`nexus-platform-frontend/.env.local` or deployment env)

| Variable | Purpose |
|---|---|
| `VITE_API_URL` | Absolute API origin (or the frontend origin when using a same-origin API proxy). Required at runtime/development and for production builds; production builds reject missing, invalid, or local/loopback values. |

---

## Deployment requirements

Production targets: Vercel for the SPA and Wasmer for the Laravel API with
Wasmer managed MySQL. This repository contains the deployment configuration;
the external apps, managed database and secrets must be provisioned by the
operator.

**Same-site requirement:** Sanctum cookie SPA authentication requires the SPA
and API to be same-site. Use a shared parent custom domain (for example
`https://app.example.com` and `https://api.example.com`) or expose the API
through a same-origin proxy/reverse proxy that supports the API's 10 MB
document uploads. Default unrelated `*.vercel.app` and `*.wasmer.app` origins
will not work reliably with cookie auth; do not use wildcard CORS or
`SESSION_SAME_SITE=none` as a workaround. See
[`nexus-platform-api/docs/PRODUCTION-SECURITY.md`](nexus-platform-api/docs/PRODUCTION-SECURITY.md)
for both supported topologies and the full variable reference.

### Backend (Wasmer)
1. Create a Wasmer app whose Root Directory is `nexus-platform-api` (so the
   nested `Anybuild` is discovered). `Anybuild` builds with Composer only (no
   npm assets) and installs runtime dependencies with `--no-dev`, serves
   `php -S 0.0.0.0:$PORT -t public`, creates writable
   `storage/`/`bootstrap/cache` directories in `prepare`, and excludes local
   `.env*`, logs, SQLite files and generated caches from the artifact. It does
   not run migrations during build/image creation and does not bake
   `config:cache` at build time (production env is injected at serve time).
2. Create/attach Wasmer managed MySQL to the app, then set production values in
   Wasmer environment variables/secrets using the actual managed values
   (`DB_NAME`, `DB_HOST`, `DB_PORT`, `DB_USERNAME`, `DB_PASSWORD`; Laravel maps
   `DB_NAME` to `DB_DATABASE` when `DB_DATABASE` is unset, and TLS options are
   enabled automatically for managed MySQL). Never invent credentials or copy
   values from another project.
3. Set `APP_ENV=production`, `APP_DEBUG=false`, a valid `APP_KEY`,
   `APP_URL=https://<api-host>`, `FRONTEND_URL=https://<spa-host>`,
   `LOG_LEVEL=warning`, `SESSION_ENCRYPT=true`,
   `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`,
   `SESSION_SAME_SITE=lax`, explicit `SANCTUM_STATEFUL_DOMAINS`,
   explicit `CORS_ALLOWED_ORIGINS=https://<spa-host>`, and `SESSION_DOMAIN`
   (shared parent domain for separate subdomains, or unset for same-origin
   proxy). Keep secrets out of Git.
4. Apply pending migrations once against the managed database
   (`php artisan migrate --force`), then run `php artisan security:check`.
   Never run `migrate:fresh`, `db:wipe`, or demo seeders in production. Verify
   `GET https://<api-host>/api/v1/health` reports `database: ok`.
5. Ensure the scheduler runs `php artisan schedule:run` every minute (meeting
   reminders run every five minutes with `withoutOverlapping()`, using shared
   database cache) and `storage/app/private` is backed up with the database.
   Queue workers are not currently required; add a supervised `queue:work` if
   queued jobs are introduced later.
6. Provide a real mail transport if verification/reset emails must be delivered;
   configure TURN if room participants are behind restrictive NATs.

### Frontend (Vercel)
1. Create/import the Vercel project with Root Directory
   `nexus-platform-frontend`; `vercel.json` sets `npm run build`, output
   `dist`, and the catch-all SPA rewrite to `index.html` for `/login`,
   `/signup`, dashboards and other client routes.
2. Set `VITE_API_URL` for Production (and Preview if used) to the deployed HTTPS
   API origin (for example `https://api.example.com`), or to the frontend origin
   if using a same-origin API proxy. Never set it to `localhost`; production
   builds reject missing, malformed or loopback values.
3. Ensure the deployed SPA host/origin is listed in the API's
   `SANCTUM_STATEFUL_DOMAINS`, `CORS_ALLOWED_ORIGINS` and `FRONTEND_URL`.
4. Verify login, session restore via `/api/v1/auth/me`, CSRF-protected write
   requests, downloads and logout against the live HTTPS origins.

---

## Documentation

- **Full project documentation (PDF):** [`docs/Nexus-Platform-Documentation.pdf`](docs/Nexus-Platform-Documentation.pdf) - architecture, features, roles, authentication, API structure, wallet/escrow design, security, setup, testing, deployment and known limitations.
- Backend production security guide: [`nexus-platform-api/docs/PRODUCTION-SECURITY.md`](nexus-platform-api/docs/PRODUCTION-SECURITY.md)
- Video meeting architecture: [`nexus-platform-api/docs/PHASE-9-VIDEO-MEETINGS.md`](nexus-platform-api/docs/PHASE-9-VIDEO-MEETINGS.md)
- Frontend video-call notes: [`nexus-platform-frontend/docs/VIDEO-CALLS.md`](nexus-platform-frontend/docs/VIDEO-CALLS.md)

---

## Known limitations

- **Simulated finance only:** wallets, deposits, withdrawals, escrows and ledger entries are in-app simulations. No real payment rails, KYC/AML, custody, card processing or bank transfers are integrated.
- **Video rooms are mesh-based with HTTP polling:** suitable for small meetings (roughly 4-5 participants). There is no SFU, recording, transcription, waiting room or advanced host controls. TURN must be configured for restrictive networks, and camera/mic/screen media could not be verified in the development environment used for the original verification.
- **Security page previews:** password change, two-factor authentication and active-session management are not implemented as backend features; the UI labels these controls as non-functional previews.
- **Email delivery:** default local mail transport is `log`; production must configure a real mail provider for verification and password reset emails.
- **Deployment:** this repository contains deployment configuration and requirements but has not been deployed as part of this project.
