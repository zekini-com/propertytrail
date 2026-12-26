<?php

declare(strict_types=1);

use App\Support\Wallboard\WallboardMeasures;
use App\Support\Wallboard\WallboardViewer;

/*
 | zekini/wallboard (standards docs/customisable-dashboards.md). The package owns the dashboard and pane tables, the
 | editor, the kiosk and the share links; PropertyTrail registers only its measures, who is looking and the tenant key.
 | Only what differs from the package's own defaults, which are merged in.
 */
return [
    'edit_right' => WallboardViewer::EDIT,

    // The same stack as every other signed-in route, so a caller is resolved to one organisation first.
    'middleware' => ['api', 'auth:sanctum', 'zekini.auth.two-factor-session'],

    'registry' => WallboardMeasures::class,

    'route_prefix' => 'api/v1/wallboard',

    // The organisation id is a hard key on every dashboard, pane, push and channel.
    'tenant_scoped' => true,

    'viewer' => WallboardViewer::class,
];
