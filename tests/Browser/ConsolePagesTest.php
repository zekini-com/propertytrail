<?php

declare(strict_types=1);

/**
 * Real-browser pass over the main pages: each must load with no uncaught error,
 * unhandled rejection or console.error (standards docs/frontend-testing.md, PTR-73).
 */
it('loads a public page in a real browser without console errors', function (string $path): void {
    visit($path)->assertNoJavaScriptErrors();
})->with(['/', '/about', '/terms', '/privacy', '/refund-and-cancellation']);

it('loads the signed-out app shell in a real browser without console errors', function (): void {
    visit('/app')->assertNoJavaScriptErrors();
});
