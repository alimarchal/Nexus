<?php

use App\Services\Workflow\Subjects\AccountOpeningSubject;

return [

    /*
    |--------------------------------------------------------------------------
    | Workflow subjects
    |--------------------------------------------------------------------------
    |
    | Each workflow definition key maps to the adapter that tells the engine
    | about the records moving through it.
    |
    */

    'subjects' => [
        'account_opening' => AccountOpeningSubject::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Password of users created by the workflow migrations
    |--------------------------------------------------------------------------
    |
    | The branch makers and checkers, desk officers, desk manager and
    | Compliance officer seeded for the account opening route get this
    | password when they are created. Existing users keep theirs.
    |
    */

    'default_user_password' => env('AOF_DEFAULT_USER_PASSWORD', 'password@999'),

];
