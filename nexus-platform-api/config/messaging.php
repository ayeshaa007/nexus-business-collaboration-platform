<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Per-recipient messaging limits
    |--------------------------------------------------------------------------
    |
    | Each sender gets a separate allowance for every recipient (or recipient
    | set in a conversation). This prevents one account from flooding a
    | specific counterpart even while it remains inside broader API limits.
    |
    */

    'max_per_recipient_per_minute' => (int) env('MESSAGING_MAX_PER_RECIPIENT_PER_MINUTE', 20),
    'decay_seconds' => (int) env('MESSAGING_RATE_LIMIT_DECAY_SECONDS', 60),

];
