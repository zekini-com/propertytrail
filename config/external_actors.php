<?php

declare(strict_types=1);

/*
 | The outside parties this app depends on to raise the alarm (standards docs/monitoring.md). Each entry names
 | the config that must be set for it to work, and the values that mean it would fail without a sound.
 */
return [
    'actors' => [
        // No probe: a probe that posts a test message cannot be told from the alert it carries, and one that
        // does not post proves nothing about whether a real alert would land.
        'ops_alerting' => [
            'label' => 'Ops alert webhook (out-of-band paging)',
            'config' => ['services.ops_alert.webhook_url'],
            'silent' => [
                'services.ops_alert.webhook_url' => [null, ''],
            ],
            'probe' => null,
            'severity' => 'critical',
            'owner' => 'noreply@zekini.co.za',
        ],
    ],
];
