<?php

/*
|--------------------------------------------------------------------------
| Core banking (CBS) integration for approved account openings
|--------------------------------------------------------------------------
|
| An approved, locked account opening request is handed to the bank's core banking system in one JSON document: the
| request, every customer / account / holder / KYC / CDD sub-table row that belongs to it, the reference data those
| rows point to, and every attachment (signatures, thumbs, photographs, scanned documents, uploaded paper-form pages).
|
| The two editions go to two systems: new (digital) form requests to the NEW core banking system, old (printed) form
| requests to the OLD one. Each has its own endpoint, token, timeout and attachment mode.
|
| Everything here is only the default: Settings > Core banking (permission "manage account opening core banking
| settings") overrides it without a deployment, and stores the tokens encrypted.
|
|   Push  Nexus POSTs the document to the edition's endpoint (operations desk, the request page, or
|         `php artisan aof:push-core-banking --pending`).
|   Pull  The core banking system reads /api/v1/core-banking/account-openings?edition=new|old with a Sanctum token
|         (abilities cbs:new, cbs:old or cbs:all) of a user who has "push account openings to core banking", then
|         confirms each one with POST .../acknowledge.
|
|   CBS_ENABLED=true                       Master switch for pushes.
|   CBS_NEW_ENDPOINT / CBS_OLD_ENDPOINT    Where pushes go (empty: the built-in sandbox, when it is on).
|   CBS_NEW_TOKEN / CBS_OLD_TOKEN          Bearer token sent with each push.
|   CBS_NEW_TIMEOUT / CBS_OLD_TIMEOUT      Seconds per push.
|   CBS_NEW_ATTACHMENTS / ..._OLD_...      inline: files as base64 in the document; reference: download links only.
|   CBS_ATTACHMENT_MAX_KB=10240            Larger files are always sent as download links.
|   CBS_SANDBOX=true                       The sandbox receivers (never on production unless switched on in Settings).
|   CBS_SANDBOX_TOKEN=...                  Token the sandbox expects (empty: any).
|   CBS_ENDPOINT / CBS_TOKEN ...           Older single-system settings, still read as the default of both editions.
*/

return [
    'enabled' => (bool) env('CBS_ENABLED', true),

    'editions' => [
        'new' => [
            'label' => 'New core banking system',
            'enabled' => (bool) env('CBS_NEW_ENABLED', true),
            'endpoint' => env('CBS_NEW_ENDPOINT', env('CBS_ENDPOINT')),
            'token' => env('CBS_NEW_TOKEN', env('CBS_TOKEN')),
            'timeout' => (int) env('CBS_NEW_TIMEOUT', env('CBS_TIMEOUT', 30)),
            'attachments' => env('CBS_NEW_ATTACHMENTS', env('CBS_ATTACHMENTS', 'inline')),
        ],
        'old' => [
            'label' => 'Old core banking system',
            'enabled' => (bool) env('CBS_OLD_ENABLED', true),
            'endpoint' => env('CBS_OLD_ENDPOINT', env('CBS_ENDPOINT')),
            'token' => env('CBS_OLD_TOKEN', env('CBS_TOKEN')),
            'timeout' => (int) env('CBS_OLD_TIMEOUT', env('CBS_TIMEOUT', 30)),
            'attachments' => env('CBS_OLD_ATTACHMENTS', env('CBS_ATTACHMENTS', 'inline')),
        ],
    ],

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
        'account_opening_cbs_transmissions', 'account_opening_comments', 'account_opening_referrals', 'activity_log', 'media', 'sessions', 'personal_access_tokens',
        'password_reset_tokens', 'jobs', 'failed_jobs', 'job_batches', 'cache', 'cache_locks', 'migrations',
    ],

    /** Columns left out of every row (secrets and framework internals). */
    'exclude_columns' => ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'],
];
