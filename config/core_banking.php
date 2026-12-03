<?php

/*
|--------------------------------------------------------------------------
| Core banking (CBS) integration for approved account openings
|--------------------------------------------------------------------------
|
| An approved, locked account opening request (new or old form) is handed to the bank's core banking system in one
| JSON document: the request, every customer / account / holder / KYC / CDD sub-table row that belongs to it, the
| reference data those rows point to, and every attachment (signatures, thumbs, photographs, scanned documents,
| uploaded paper-form pages).
|
| Two ways, use either or both:
|   Push  Nexus POSTs the document to CBS_ENDPOINT ("Send to core banking" on the request page, or
|         `php artisan aof:push-core-banking --pending`).
|   Pull  The core banking system reads /api/v1/core-banking/account-openings with a Sanctum token of a user who has
|         "push account openings to core banking", then confirms each one with POST .../acknowledge.
|
|   CBS_ENABLED=true                     Allow pushes (off: the button and the command refuse).
|   CBS_ENDPOINT=https://cbs.bank/aof    Where pushes go. Leave empty to use the built-in sandbox.
|   CBS_TOKEN=...                        Bearer token sent with each push.
|   CBS_TIMEOUT=30                       Seconds per push.
|   CBS_ATTACHMENTS=inline               inline: files as base64 in the document; reference: download links only.
|   CBS_ATTACHMENT_MAX_KB=10240          Larger files are always sent as download links.
|   CBS_SANDBOX=true                     Turn the sandbox receiver on (never on production).
|   CBS_SANDBOX_TOKEN=...                Token the sandbox expects (defaults to CBS_TOKEN).
*/

return [
    'enabled' => (bool) env('CBS_ENABLED', true),

    'endpoint' => env('CBS_ENDPOINT'),

    'token' => env('CBS_TOKEN'),

    'timeout' => (int) env('CBS_TIMEOUT', 30),

    'attachments' => env('CBS_ATTACHMENTS', 'inline'),

    'attachment_max_kb' => (int) env('CBS_ATTACHMENT_MAX_KB', 10240),

    /** Disk the account opening files (signatures, scans, photographs ...) are stored on. */
    'disk' => env('CBS_ATTACHMENT_DISK', 'public'),

    'sandbox' => [
        'enabled' => (bool) env('CBS_SANDBOX', env('APP_ENV', 'production') !== 'production'),
        'token' => env('CBS_SANDBOX_TOKEN', env('CBS_TOKEN')),
    ],

    /**
     * Tables never followed when the payload walks the foreign keys down from the request, customer and account:
     * logs, integration bookkeeping and framework tables.
     */
    'exclude_tables' => [
        'account_opening_cbs_transmissions', 'activity_log', 'media', 'sessions', 'personal_access_tokens',
        'password_reset_tokens', 'jobs', 'failed_jobs', 'job_batches', 'cache', 'cache_locks', 'migrations',
    ],

    /** Columns left out of every row (secrets and framework internals). */
    'exclude_columns' => ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'],
];
