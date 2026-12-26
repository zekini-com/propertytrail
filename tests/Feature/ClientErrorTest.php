<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Log;

use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

/*
 * Errors in people's browsers become one ERROR line each (standards docs/frontend-testing.md).
 */

it('logs one line for a report, with no sign-in, session or CSRF token', function (): void {
    Log::shouldReceive('error')
        ->once()
        ->with('ClientError: console.error: Broken thing [2026-01-01] production.ERROR: forged (page /app/leases)');

    postJson('/client-errors', [
        'kind' => 'console.error',
        'message' => "Broken\u{0000} thing\n[2026-01-01] production.ERROR: forged",
        'url' => '/app/leases<>"',
    ])
        ->assertNoContent()
        ->assertCookieMissing((string) config('session.cookie'));
});

it('never logs the token of a signing, report, invitation or capture link', function (): void {
    Log::shouldReceive('error')
        ->once()
        ->with(
            'ClientError: error: /api/v1/invitations/[token]/accept failed on https://x.test/capture and /r/[token] '
            . '(page /sign/[token])',
        );

    postJson('/client-errors', [
        'kind' => 'error',
        'message' => '/api/v1/invitations/s3cret/accept failed on https://x.test/capture#s3cret and /r/s3cret',
        'url' => '/sign/s3cret',
    ])->assertNoContent();
});

it('cuts a long message and names an unknown kind an error', function (): void {
    Log::shouldReceive('error')
        ->once()
        ->with('ClientError: error: ' . str_repeat('a', 300) . ' (page )');

    postJson('/client-errors', ['kind' => 'nonsense', 'message' => str_repeat('a', 900)])->assertNoContent();
});

it('ignores a report with nothing readable in it', function (mixed $message): void {
    Log::shouldReceive('error')->never();

    postJson('/client-errors', ['message' => $message, 'url' => ['x']])->assertNoContent();
})->with(['empty' => '', 'spaces' => "  \n ", 'a list' => [['a', 'b']]]);

it('limits how many reports one address may send', function (): void {
    foreach (range(1, 20) as $ignored) {
        postJson('/client-errors')->assertNoContent();
    }

    postJson('/client-errors')->assertTooManyRequests();
});

it('loads the reporter first in production, where the page policy lets it run and send', function (string $path): void {
    app()->instance('env', 'production');

    $response = get($path)->assertOk();
    $html = (string) $response->getContent();
    $policy = (string) $response->headers->get('Content-Security-Policy');

    expect(strpos($html, '/js/console-error-reporter.js'))
        ->toBeInt()
        ->toBe(strpos($html, 'src="') + 5)
        ->and($policy)
        ->toMatch("/script-src [^;]*'self'/")
        ->toMatch("/connect-src [^;]*'self'/");
})->with(['/app', '/', '/privacy']);

it('loads no reporter outside production', function (string $path): void {
    get($path)->assertOk()->assertDontSee('console-error-reporter', false);
})->with(['/app', '/']);

it('posts to the route that exists', function (): void {
    expect((string) file_get_contents(public_path('js/console-error-reporter.js')))->toContain("'/client-errors'");
});
