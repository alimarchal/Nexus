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
|   AOF_STRICT_STEPS=true             Step-wise wizard: a step opens only when the steps before it are
|                                      complete, and Save & Continue moves on only when the step is
|                                      complete. Set false to let staff jump between steps freely.
|   AOF_PAPER_UPLOADS_DISK=local      Disk for the signatures, thumb impressions and documents uploaded on an old
|                                      (paper) form. Keep it private: they are opened only through the request page.
|
*/

return [
    'minimum_initial_deposit' => (float) env('AOF_MINIMUM_INITIAL_DEPOSIT', 500),

    'paper_uploads_disk' => env('AOF_PAPER_UPLOADS_DISK', 'local'),

    'strict_steps' => (bool) env('AOF_STRICT_STEPS', true),
];
