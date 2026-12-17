# Phase 9 — Real-time video meetings

Phase 9 turns scheduled virtual meetings into working video rooms. Laravel is the
control plane (authorization, room lifecycle, presence, short-lived credentials
and WebRTC signalling); audio/video/screen media flows directly between browsers
over WebRTC peer connections. No media is recorded or relayed by the API.

## Why this architecture

The platform already had scheduled meetings, invitations, roles and policies, but
no SFU, TURN service, managed RTC provider or provider credentials. Those are
infrastructure decisions with cost and data-residency implications, so Phase 9
uses the smallest stack that can be verified end-to-end inside the repository:

- **WebRTC peer-to-peer mesh** for media.
- **HTTP polling signalling** through Laravel (no WebSocket server to deploy).
- **Laravel-issued room tokens** for entry, independent of the Sanctum session.

Trade-offs are documented under [Limitations](#limitations).

```
Browser A ── HTTPS (authorized API calls + SDP/ICE polling) ──┐
    │                                                          ▼
    │                                              Laravel API (control plane)
    │                                                - policies / join window
    │                                                - room + presence state
    │                                                - short-lived tokens
    │                                                - transient SDP/ICE relay
    │                                                          ▲
Browser B ── HTTPS (authorized API calls + SDP/ICE polling) ──┘
    │
    └──────────── WebRTC media (DTLS-SRTP, direct) ────────────┘
```

## Data model

New additive tables (no existing columns removed or rewritten):

| Table | Purpose | Important columns |
|---|---|---|
| `meeting_rooms` | One room per meeting, created when the organizer starts | `public_id`, unique `meeting_id`, `status`, `started_at`, `ended_at`, `started_by_id`, `ended_by_id` |
| `meeting_room_sessions` | One entry per authorized join | `public_id`, `meeting_room_id`, `user_id`, `token_hash` (SHA-256), `joined_at`, `last_seen_at`, `expires_at`, `left_at`, `ended_reason`, IP/user agent |
| `meeting_signals` | Transient WebRTC negotiation messages | `meeting_room_id`, `sender_id`, nullable `target_user_id`, `type`, `payload` (JSON), `expires_at` |

Signals are short-lived: expired rows are deleted lazily whenever a client polls.
Only a hash of each room token is stored; the plain token is returned once from
the join endpoint.

### Room lifecycle

1. The organizer opens the room (`start`). Starting is explicit; another
   participant joining never starts the room.
2. Accepted invitees and the organizer join while the room is active **and**
   inside the join window.
3. Participants heartbeat (presence) and exchange signalling.
4. The organizer ends the room (`end`), or the meeting is cancelled/completed.
   Ending is terminal: the room cannot be restarted or rejoined.
5. Leaving only ends that participant's session; it can be rejoined while the
   room stays active.

Join window defaults: opens `MEETING_JOIN_WINDOW_MINUTES` (15) before the start
and closes `MEETING_GRACE_MINUTES` (30) after the scheduled end.

## API

All routes live under the existing authenticated `api/v1` group.

| Method | Path | Authorization |
|---|---|---|
| GET | `meetings/{meeting}/room` | `view` — meeting participants only; never returns a token |
| POST | `meetings/{meeting}/room/start` | `startRoom` — organizer, scheduled, virtual |
| POST | `meetings/{meeting}/room/join` | `joinRoom` — organizer or **accepted** invitee, scheduled, virtual, inside join window |
| POST | `meeting-rooms/{room}/heartbeat` | room token + active session + `joinRoom` |
| GET | `meeting-rooms/{room}/signals?since={id}` | room token + active session |
| POST | `meeting-rooms/{room}/signals` | room token + active session; target must be in the room |
| POST | `meeting-rooms/{room}/leave` | room token + active session |
| POST | `meeting-rooms/{room}/end` | `endRoom` — organizer only; broadcasts `room_ended` |

Room-scoped routes accept the token in the `X-Meeting-Token` header and are
throttled to 240 requests/minute per user.

The join response returns `room`, `session` (including the one-time plain token),
`participants`, `iceServers` and the current signal cursor. Room tokens expire
after `MEETING_ROOM_SESSION_TTL_MINUTES` (240 by default); rejoining invalidates
the previous token for that user.

## Authorization and security

- Every endpoint re-authorizes on the server. Frontend participant IDs, roles and
  permissions are never trusted.
- Entry requires an authenticated participant of the meeting. The organizer does
  not need an invitation row; everyone else must have an **accepted** invitation.
  Pending, declined, removed or unrelated users are rejected.
- Knowing a meeting ID or room ID is not enough: a valid, unexpired, un-left room
  token bound to the authenticated user is also required.
- Tokens are 64 random characters, stored only as SHA-256 hashes, and scoped to a
  single room/user session.
- Signal targets are validated against active room sessions; the server-only
  signal types (`room_ended`, lifecycle messages) are rejected from clients.
- Payloads are bounded (`MEETING_SIGNAL_MAX_PAYLOAD_BYTES`, default 16 KB) and
  retained for `MEETING_SIGNAL_RETENTION_MINUTES` (default 3).
- Presence only counts unexpired sessions seen within
  `MEETING_PRESENCE_STALE_SECONDS` (default 20).
- Media is encrypted in transit by WebRTC (DTLS-SRTP). The API never sees media.
- No permanent provider credentials are stored or exposed. When TURN is
  configured, each join response mints a short-lived coturn REST credential
  scoped to that participant and expiry time; static credentials are never
  returned.

## Configuration

Placeholders are in `nexus-platform-api/.env.example`. All values are optional;
defaults keep local development working.

| Variable | Default | Meaning |
|---|---|---|
| `MEETING_JOIN_WINDOW_MINUTES` | `15` | Minutes before the start that the room opens |
| `MEETING_GRACE_MINUTES` | `30` | Minutes after the end that joining stays open |
| `MEETING_ROOM_SESSION_TTL_MINUTES` | `240` | Room token lifetime |
| `MEETING_SIGNAL_RETENTION_MINUTES` | `3` | How long SDP/ICE messages are kept |
| `MEETING_SIGNAL_MAX_PAYLOAD_BYTES` | `16384` | Maximum accepted signalling payload |
| `MEETING_PRESENCE_STALE_SECONDS` | `20` | Presence cutoff after the last heartbeat |
| `MEETING_STUN_URLS` | `stun:stun.l.google.com:19302` | Comma-separated STUN URLs |
| `MEETING_TURN_URLS` | empty | Comma-separated TURN URLs |
| `MEETING_TURN_SECRET` | empty | coturn REST shared secret used to mint per-participant credentials |
| `MEETING_TURN_CREDENTIAL_TTL_SECONDS` | `3600` | Lifetime of issued TURN credentials |

### STUN, TURN and SFU in production

- **STUN** (the default public Google server) is enough for many local and home
  networks. Self-host a STUN server for reliability and privacy.
- **TURN** is required when either peer is behind a restrictive NAT/firewall.
  Deploy coturn (or a managed TURN service) with `use-auth-secret` and
  `static-auth-secret` set to `MEETING_TURN_SECRET`, then set `MEETING_TURN_URLS`.
  Each join response includes a username of `{expiry}:{userPublicId}` and a
  base64 HMAC-SHA1 credential valid until that expiry; rotate the shared secret
  to invalidate outstanding credentials.
- **SFU** (LiveKit, mediasoup, Janus, …) is not configured. Adopt one when rooms
  routinely exceed a handful of participants, when recording is required, or when
  bandwidth must be managed server-side. The backend contract (authorized join →
  short-lived credentials → participant presence) maps cleanly onto an SFU token
  flow.

## Frontend integration

- `/video-call` lists confirmed virtual meetings with a room entry point.
- `/video-call/:meetingId` is the pre-join screen (camera/mic preview, join with
  or without media, join-window and authorization messaging) and the in-call UI.
- Meeting details and the upcoming-meetings card link to the same room.
- The call view renders local and remote tiles, connection state, mic/camera
  toggles, screen share, participant list, leave and (organizer-only) end.
- Media is optional: if `getUserMedia` is unavailable or never resolves, users
  can join without media and enable it later. A 15-second request timeout avoids
  a permanently pending pre-join screen.
- Signalling: poll `GET /signals` about once per second, heartbeat every four
  seconds, and POST local SDP/ICE/media-state/screen-state messages.
- The peer that should create the offer is chosen deterministically from the two
  user IDs, so reconnects cannot deadlock on join order. Simultaneous offers are
  rolled back and the remote offer is accepted.
- The backend normalizes SDP line terminators before relaying, because request
  sanitising trims trailing whitespace and browsers reject an SDP without its
  final CRLF.

### Running two authenticated sessions locally

Use different hostnames so cookies stay separate, for example:

- Session A: frontend `http://127.0.0.1:5173`, API `http://127.0.0.1:8010`
- Session B: frontend `http://localhost:5174`, API `http://localhost:8011`

Start the second API with matching CORS/Sanctum settings:

```powershell
$env:CORS_ALLOWED_ORIGINS='http://localhost:5174'
$env:SANCTUM_STATEFUL_DOMAINS='localhost,localhost:5174'
$env:FRONTEND_URL='http://localhost:5174'
php artisan serve --host=localhost --port=8011
```

and the second Vite server with `VITE_API_URL=http://localhost:8011`. Browsers
require a secure context for camera/mic: `localhost` and `127.0.0.1` qualify,
plain-HTTP LAN addresses do not.

## Tests

Backend coverage is in `tests/Feature/MeetingRoomTest.php`:

- authentication required on every room route
- organizer-only start/end; start is rejected for non-virtual or non-scheduled meetings
- accepted-participant join; pending/declined/removed/outsider rejection
- join-window enforcement and terminal ended rooms
- token binding, expiry, left-session and rejoin invalidation
- signal exchange only between active room participants, target validation,
  server-only type rejection, payload bounds and SDP terminator normalization
- presence via heartbeat/leave
- meeting cancellation and completion ending the room

Run:

```bash
php artisan test
vendor/bin/pint --test
```

## Browser verification (two authenticated sessions)

Verified with two separate browser sessions (Sarah, organizer; Michael, accepted
invitee) on separate hostnames and API instances:

- both joined the same room without media and saw each other and a participant
  count of two
- each side's peer connection reached `connected/connected` and the tiles showed
  Connected
- a leave returned the leaver to pre-join, dropped them from the other side's
  presence, and a rejoin re-established the peer connection
- mic/camera toggles surfaced clear "no device available" errors
- ending as the organizer closed the room for the other participant immediately
  and the ended room rejected further entry
- an end request sent with a participant's session returned `403`
- no application console errors were observed

Camera/microphone and screen-sharing media could **not** be exercised: this
environment has no usable capture device and the browser never showed a
permission prompt (`getUserMedia` remained pending; device labels were empty).
Media transmission is therefore unverified, not "working". Screen sharing is
likewise unverified.

## Limitations

- Mesh topology: each participant connects to every other participant. Practical
  for small meetings (roughly up to 4–5 people); use an SFU beyond that.
- HTTP polling gives sub-second but not instantaneous signalling. Moving to a
  WebSocket/Reverb channel or an SFU is the natural scale-up.
- Public STUN is the default; TURN is unset, so restrictive networks may fail to
  connect until TURN is configured.
- No recording, transcription, virtual backgrounds, waiting room, or host
  controls beyond end-meeting.
- Duplicate signal delivery (e.g. a poll retry) can cause a repeated answer; the
  glare/rollback handling keeps this non-fatal but it is not deduplicated.
- Presence is heartbeat-based, so a participant disappears after the stale
  timeout rather than instantly on a hard disconnect.
- TURN credentials are client-visible for the lifetime of their TTL; keep the
  TTL short and rotate `MEETING_TURN_SECRET` if it leaks.
- Camera/mic/screen media was not verified in this environment.

## Deployment checklist

- Serve the SPA and API over HTTPS (secure context is required for media).
- Run `php artisan migrate --force` (additive migrations only).
- Set the frontend origin in `CORS_ALLOWED_ORIGINS`, `SANCTUM_STATEFUL_DOMAINS`
  and `FRONTEND_URL`.
- Configure STUN/TURN; monitor relay usage and set credential TTLs.
- Keep the room routes behind the existing authentication and throttle; consider
  lowering the signal retention and payload limits for stricter environments.
- Plan an SFU migration before enabling larger rooms or recording.
