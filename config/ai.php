<?php

/*
 | AI review of captured rooms (card PTR-30, spec 5.7 and 16).
 |
 | Off unless AI_REVIEW_ENABLED is true: nothing is sent anywhere and nothing is called.
 | Nothing here is a vendor in code; the leg is read from this file.
 |
 | What a provider is sent: the photos of one room (re-encoded, so camera metadata such as GPS is
 | dropped) and the room's name. Never a tenant name, contact, lease reference, address or property name.
 | Aegis checks each of them first (services.aegis) and only what it calls clean is sent; a held photo is
 | marked on its evidence link for a person. Without Aegis configured the review is off.
 |
 | Fleet standard docs/ai-provider-rotation.md: `carries` is `customer` (property photos), so a leg
 | must clear both data gates. Anthropic's paid API does (docs/ai-providers.md, 2026-10-22).
 |
 | DEVIATION from section 1 (two distinct vendors per chain), written here as section 8 asks:
 | the chain has one vendor today because no second vision provider clears the customer-data gates.
 | When every leg fails the review fails closed with "unavailable"; it never invents a flag.
 | A second cleared vendor is added to `chain` as another entry, with no code change.
 */
return [
    'review' => [
        'enabled' => (bool) env('AI_REVIEW_ENABLED', false),
        'task' => 'vision',
        'carries' => 'customer',
        'chain' => ['anthropic'],
        'max_photos_per_room' => 6,
        'max_rooms_per_run' => 40,
        // Calls per UTC month across the app; the fleet's allowance is shared (ai-inference.md 1a).
        // Each organisation is held to its own plan first (config/plans.php, ai_review_monthly_calls).
        'monthly_call_cap' => (int) env('AI_REVIEW_MONTHLY_CALL_CAP', 2000),
    ],

    'providers' => [
        'anthropic' => [
            'vendor' => 'anthropic',
            'tier' => 'paid',
            'carries' => 'customer',
            'url' => env('ANTHROPIC_API_URL', 'https://api.anthropic.com'),
            'key' => env('ANTHROPIC_API_KEY'),
            'model' => env('AI_REVIEW_ANTHROPIC_MODEL', 'claude-haiku-5-5'),
        ],
    ],
];
