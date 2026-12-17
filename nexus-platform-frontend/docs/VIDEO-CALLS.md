# Video calls (Phase 9)

The frontend joins real WebRTC rooms created by the API for scheduled virtual
meetings. Media travels directly between browsers; the API is used for
authorization, presence and signalling.

## Routes and entry points

| Route | Purpose |
|---|---|
| `/video-call` | Confirmed virtual meetings with a room entry point |
| `/video-call/:meetingId` | Pre-join preview, then the in-call room |

Entry points also exist in the meeting details modal and the upcoming-meetings
card. Every entry resolves to the same authorized room page.

## Flow

1. The page loads room details (`GET /meetings/{id}/room`). This never returns a
   token and drives the pre-join copy: join window, join/start/end permissions
   and the reason entry is unavailable.
2. The organizer starts the room if needed (`POST …/room/start`). Other
   participants only join after the organizer has started it.
3. Join (`POST …/room/join`) returns the room, participant session plus a
   one-time room token, current participants, ICE servers and the signal cursor.
   The token is kept in component state and sent as `X-Meeting-Token` on every
   room request; it is never written to storage.
4. The call view polls signals (~1s), heartbeats (~4s), and posts SDP, ICE,
   media-state and screen-state messages.
5. Leave ends the participant session and returns to pre-join; the organizer's
   end closes the room for everyone.

## Components

- `src/pages/videocall/VideoCallPage.jsx` — meets listing and room entry.
- `src/pages/videocall/MeetingRoomPage.jsx` — room data, pre-join preview, media
  permissions/timeout, join/leave/end orchestration.
- `src/components/videocall/VideoCall.jsx` — WebRTC mesh, signalling/presence
  loops, tiles, controls, confirmations.
- `src/utils/videoCall.js` — error mapping, duration/connection labels,
  deterministic offer-initiator rule.
- `src/api/meetings.js` — `meetingRoomsApi`; sends `X-Meeting-Token`.

## Media behaviour

- Camera/mic are optional. The preview requests them on demand and gives up after
  15 seconds so a silent `getUserMedia` cannot block joining; users can join
  without media and enable it later.
- Mic/camera toggles only change local track `enabled` state and broadcast
  `media_state`; without a local track they show an explanatory error.
- Screen sharing uses `getDisplayMedia`, swaps the outgoing video track and
  broadcasts `screen_state`. It is unsupported when the browser lacks the API.
- The offer initiator is chosen from the two user IDs so both sides always agree,
  including after reconnects. Simultaneous offers roll back instead of deadlocking.
- Remote tiles show Connecting/Connected from the peer connection state.

## Local development

Use two hostnames so each session has its own cookies:

- `http://127.0.0.1:5173` with `VITE_API_URL=http://127.0.0.1:8010`
- `http://localhost:5174` with `VITE_API_URL=http://localhost:8011`

Start the second API with `CORS_ALLOWED_ORIGINS`, `SANCTUM_STATEFUL_DOMAINS` and
`FRONTEND_URL` pointing at `http://localhost:5174`. Sign in as two different
users, open the same meeting on both, start the room as the organizer and join.

Camera/mic require a secure context: `localhost` and `127.0.0.1` are accepted,
plain-HTTP LAN origins are not.

## Limitations

Media transmission (camera/mic/screen) was not verifiable in the development
environment used for Phase 9 because no capture device or permission prompt was
available. The signalling path, presence, join/leave/rejoin and organizer end
were verified across two real browser sessions. See
`nexus-platform-api/docs/PHASE-9-VIDEO-MEETINGS.md` for architecture, TURN/SFU
guidance and the full security model.
