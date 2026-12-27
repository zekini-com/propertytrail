<?php

declare(strict_types=1);

/*
 | Sign-in (zekini/sign-in). Only what differs from the package's own defaults, which are merged in under these.
 | PropertyTrail is internal (standards docs/authentication.md section 10.1): nobody can sign themselves up, so
 | there is no register route, and a stranger is told to ask an administrator.
 */
return [
    'landing_route' => 'app',
    'login_route' => 'login',
    'register_route' => null,
];
