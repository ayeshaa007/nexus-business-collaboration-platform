<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Document upload and storage quotas
    |--------------------------------------------------------------------------
    |
    | Quotas apply per document owner. Soft-deleted documents stay inside the
    | totals because their private files are retained for the audit trail.
    |
    */

    'max_per_user' => (int) env('DOCUMENTS_MAX_PER_USER', 100),
    'max_storage_bytes_per_user' => (int) env('DOCUMENTS_MAX_STORAGE_BYTES_PER_USER', 268435456),

];
