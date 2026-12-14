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

    'turn_username' => env('MEETING_TURN_USERNAME'),
    'turn_credential' => env('MEETING_TURN_CREDENTIAL'),

];
