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

];
