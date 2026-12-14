<?php

declare(strict_types=1);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(fn() => resetTenant());

it('publishes only the endpoints an outside caller may use', function (): void {
    $paths = array_keys(get('/docs/api.json')->assertOk()->json('paths'));

    expect($paths)->toEqualCanonicalizing(['/v2/health', '/v2/pilot-enquiries']);
});

it('serves the public reference without a sign-in and keeps it out of search results', function (): void {
    get('/docs/api')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

it('refuses the internal reference to a visitor and to a signed-in customer', function (string $path): void {
    get($path)->assertForbidden();

    ['user' => $user] = tenantUser('docs-customer');
    actingAs($user);

    get($path)->assertForbidden();
})->with(['/docs/internal', '/docs/internal.json']);
