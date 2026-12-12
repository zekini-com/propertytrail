<?php

declare(strict_types=1);

// The one source for how this product presents itself to crawlers and machines (standards
// docs/discoverability.md §1).
return [
    'name' => 'PropertyTrail',

    // The category a buyer would type (§4).
    'category' => 'property inspection software',

    // ONE sentence, owned by Marketing (§3). Never re-typed anywhere else in the source.
    'description' => 'Capture a property condition on your phone, collect both signatures and keep a signed PDF with the record.',

    // 'index' or 'noindex' (§6). Committed, never an env var: flipping it is a reviewed, dated commit.
    'indexing' => 'index',

    // Third-party profiles that exist today (§2). Empty is a valid answer.
    'same_as' => [],

    // Search-engine verification tokens (§7). Unset renders no tag at all.
    'verification' => [
        'bing' => env('BING_SITE_VERIFICATION'),
        'google' => env('GOOGLE_SITE_VERIFICATION'),
    ],

    // Claims allowed past the §5 ratchet, each with where its proof is read.
    'claims' => [],
];
