<?php

declare(strict_types=1);

use App\Support\PropertyTrailSteps;

return [
    'map' => PropertyTrailSteps::class,

    // The path of the sign-in page. A redirect to it means "sign in first", which is no outcome yet.
    'sign_in_path' => '/login',

    // Who gets the report on Mondays, and on the day after one with errors.
    'mail_to' => env('STEP_COUNTS_MAIL_TO'),

    // False: routes/console.php schedules both commands, in business time like every other task here.
    'schedule' => false,

    // This product's own client in Pulse, scope steps:write. Never the browser write key.
    'pulse' => [
        'client_id' => env('PULSE_STEPS_CLIENT_ID'),
        'client_secret' => env('PULSE_STEPS_CLIENT_SECRET'),
    ],
];
