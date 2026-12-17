<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Meeting room lifecycle
    |--------------------------------------------------------------------------
    |
    | A room may only be opened shortly before the scheduled start and remains
    | joinable for a short grace period after the scheduled end.
    |
    */

    'join_window_minutes' => (int) env('MEETING_JOIN_WINDOW_MINUTES', 15),
    'grace_minutes' => (int) env('MEETING_GRACE_MINUTES', 30),
    'session_ttl_minutes' => (int) env('MEETING_ROOM_SESSION_TTL_MINUTES', 240),

    /*
    |--------------------------------------------------------------------------
    | Signaling
    |--------------------------------------------------------------------------
    |
    | Signaling is intentionally HTTP based. WebRTC media never passes through
    | Laravel; only SDP/ICE messages are stored temporarily for polling.
    |
    */

    'signal_retention_minutes' => (int) env('MEETING_SIGNAL_RETENTION_MINUTES', 3),
    'signal_max_payload_bytes' => (int) env('MEETING_SIGNAL_MAX_PAYLOAD_BYTES', 16384),
    'presence_stale_seconds' => (int) env('MEETING_PRESENCE_STALE_SECONDS', 20),

    /*
    |--------------------------------------------------------------------------
    | ICE servers
    |--------------------------------------------------------------------------
    |
    | STUN is sufficient for many local and home networks. A TURN relay is
    | required for restrictive NAT/firewall environments. TURN credentials are
    | client-scoped, not server secrets, but production deployments should
    | prefer short-lived credentials instead of static values.
    |
    */

    'stun_urls' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('MEETING_STUN_URLS', 'stun:stun.l.google.com:19302')),
    ))),

    'turn_urls' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('MEETING_TURN_URLS', '')),
    ))),

    /*
    | TURN credentials are minted per participant using the coturn REST API
    | shared-secret scheme (time-limited username plus HMAC-SHA1 credential).
    | A static username/credential must never be exposed to clients.
    */
    'turn_secret' => env('MEETING_TURN_SECRET'),
    'turn_credential_ttl_seconds' => (int) env('MEETING_TURN_CREDENTIAL_TTL_SECONDS', 3600),

    /*
    |--------------------------------------------------------------------------
    | Meeting invitation abuse limits
    |--------------------------------------------------------------------------
    |
    | Limits are scoped to an organizer/recipient pair. Pending invitations are
    | counted across scheduled meetings so one organizer cannot flood a target's
    | invitation list. The rolling window additionally caps how often the same
    | recipient can be invited even if earlier invitations are removed.
    |
    */

    'invitation_max_per_recipient' => (int) env('MEETING_INVITATION_MAX_PER_RECIPIENT', 10),
    'invitation_window_minutes' => (int) env('MEETING_INVITATION_WINDOW_MINUTES', 60),
    'pending_invitation_limit_per_recipient' => (int) env('MEETING_PENDING_INVITATION_LIMIT_PER_RECIPIENT', 5),

];
