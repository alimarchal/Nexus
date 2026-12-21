<?php

/*
|--------------------------------------------------------------------------
| Account Opening (AOF) module settings
|--------------------------------------------------------------------------
|
|   AOF_MINIMUM_INITIAL_DEPOSIT=500   Smallest initial deposit (in the account currency)
|                                      accepted on the Account and Due Diligence steps.
|
|   The route a request takes (branch maker, branch checker, Operations desk, Compliance, desk manager,
|   core banking) and who may act at each stage are set in Settings > Workflows, not here.
|
|   AOF_NEW_FORM_ENABLED=true         Whether the new / the old Account Opening Form can be started. Settings >
|   AOF_OLD_FORM_ENABLED=true         Account opening forms overrides these once saved there. Switching a form off
|                                      stops new requests only; one already started carries on.
|
|   AOF_STRICT_STEPS=true             Step-wise wizard: a step opens only when the steps before it are
|                                      complete, and Save & Continue moves on only when the step is
|                                      complete. Set false to let staff jump between steps freely.
|   AOF_PAPER_UPLOADS_DISK=local      Disk for the signatures, thumb impressions and documents uploaded on an old
|                                      (paper) form. Keep it private: they are opened only through the request page.
|   AOF_FILES_DISK=local              Disk for the photograph, witness signature, specimen signatures, thumbs, stamps
|                                      and documents of a new form. Keep it private: they open only through a route
|                                      behind login. `php artisan aof:move-files-to-private` moves older ones there.
|
|   AOF_TIMEZONE=Asia/Karachi         The clock for times on screen and print, "today" and due dates. Times are stored
|                                      in UTC whatever this says, so leave APP_TIMEZONE=UTC as it is.
|   AOF_TAT_INDIVIDUAL_WORKING_DAYS=2 SBP turnaround in working days, from the branch's submission to the decision:
|   AOF_TAT_ENTITY_WORKING_DAYS=5     individual / joint / sole and Government / company / NGO forms. Values above
|                                      the SBP limit are capped to it. Holidays are kept in Settings > Holidays.
|
*/

return [
    // The clock staff see and working days follow (#341). Times are stored in the app time zone (UTC).
    'timezone' => env('AOF_TIMEZONE', 'Asia/Karachi'),

    'minimum_initial_deposit' => (float) env('AOF_MINIMUM_INITIAL_DEPOSIT', 500),

    'paper_uploads_disk' => env('AOF_PAPER_UPLOADS_DISK', 'local'),

    'files_disk' => env('AOF_FILES_DISK', 'local'),

    'strict_steps' => (bool) env('AOF_STRICT_STEPS', true),

    'forms' => [
        'new' => (bool) env('AOF_NEW_FORM_ENABLED', true),
        'old' => (bool) env('AOF_OLD_FORM_ENABLED', true),
    ],

    // SBP turnaround (#325): working days (Monday to Friday, less Settings > Holidays) from the branch's submission
    // to the decision. Never above the SBP limit (2 and 5): App\Support\AccountOpeningTurnaround caps them.
    'turnaround_working_days' => [
        'individual_joint_sole' => (int) env('AOF_TAT_INDIVIDUAL_WORKING_DAYS', 2),
        'entity' => (int) env('AOF_TAT_ENTITY_WORKING_DAYS', 5),
    ],
];
