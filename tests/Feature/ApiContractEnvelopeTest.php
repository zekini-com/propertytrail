<?php

declare(strict_types=1);

use App\Adapters\ZekiniMailAdapter;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Zekini\ApiContract\RequestContext;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(fn() => resetTenant());

it('wraps a success in the envelope', function (): void {
    getJson('/api/v2/version')
        ->assertOk()
        ->assertJsonStructure([
            'meta' => [
                'request_id',
                'correlation_id',
                'service',
                'service_version',
                'api_version',
                'timestamp',
                'processing_time_ms',
                'environment',
            ],
            'request' => ['headers', 'payload'],
            'data',
            'error',
        ])
        ->assertJsonPath('data.version', config('app.version'))
        ->assertJsonPath('error', null)
        ->assertJsonPath('meta.api_version', 'v2')
        ->assertJsonPath('meta.service', 'propertytrail');
});

it('wraps a validation failure in the envelope', function (): void {
    postJson('/api/v2/pilot-enquiries', ['name' => 'Llew', 'email' => 'not-an-email', 'company' => 'Example Estates'])
        ->assertUnprocessable()
        ->assertJsonPath('data', null)
        ->assertJsonPath('error.code', 'VALIDATION_ERROR')
        ->assertJsonStructure(['meta' => ['request_id'], 'request', 'error' => ['message', 'details' => ['email']]]);
});

it('wraps an auth failure in the envelope', function (): void {
    getJson('/api/v2/properties')
        ->assertUnauthorized()
        ->assertJsonPath('data', null)
        ->assertJsonPath('error.code', 'UNAUTHENTICATED')
        ->assertJsonStructure(['meta' => ['request_id'], 'request']);
});

it('leaves the v1 routes unwrapped', function (): void {
    getJson('/api/v1/version')
        ->assertOk()
        ->assertJsonPath('version', config('app.version'))
        ->assertJsonMissingPath('meta');

    postJson('/api/v1/pilot-enquiries', ['name' => 'Llew', 'email' => 'not-an-email', 'company' => 'Example Estates'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email'])
        ->assertJsonMissingPath('meta');
});

it('echoes no payload or credentials', function (): void {
    $response = postJson(
        '/api/v2/pilot-enquiries',
        ['email' => 'bad', 'password' => 'hunter2-secret', 'nested' => ['token' => 'nested-token-value']],
        ['Authorization' => 'Bearer bearer-secret-value'],
    );

    $response->assertJsonPath('request.payload', [])->assertJsonMissingPath('request.headers.Authorization');
    expect($response->getContent())
        ->not->toContain('hunter2-secret')
        ->not->toContain('nested-token-value')
        ->not->toContain('bearer-secret-value');
});

it("propagates the caller's ids", function (): void {
    getJson('/api/v2/version', ['X-Request-ID' => 'req-1', 'X-Correlation-ID' => 'corr-1'])
        ->assertOk()
        ->assertJsonPath('meta.request_id', 'req-1')
        ->assertJsonPath('meta.correlation_id', 'corr-1')
        ->assertHeader('X-Request-ID', 'req-1')
        ->assertHeader('X-Correlation-ID', 'corr-1');
});

it('makes an id when the caller sends none', function (): void {
    $meta = getJson('/api/v2/version')->assertOk()->json('meta');

    expect(Str::isUuid($meta['request_id']))->toBeTrue()->and($meta['correlation_id'])->toBe($meta['request_id']);
});

it('does not leak ids between requests', function (): void {
    getJson('/api/v2/version', ['X-Request-ID' => 'req-first'])->assertJsonPath('meta.request_id', 'req-first');

    $second = getJson('/api/v2/version')->assertOk();

    expect($second->json('meta.request_id'))
        ->not->toBe('req-first')->and(Str::isUuid($second->json('meta.request_id')))->toBeTrue()->and($second->json(
            'request.headers',
        ))
        ->not->toHaveKey('X-Request-ID');
});

it('sends the correlation headers on outbound fleet calls', function (): void {
    config(['services.fleet_mail.url' => 'https://mail.example.test']);
    Cache::put('fleet_token.fleet_mail.machine:api', 'machine-token', 60);
    Http::fake(['mail.example.test/*' => Http::response(['data' => ['id' => 'm-1']], 201)]);

    $context = app(RequestContext::class);
    $context->requestId = 'req-parent';
    $context->correlationId = 'corr-shared';

    app(ZekiniMailAdapter::class)->send([
        'idempotency_key' => 'k-1',
        'to' => 'tenant@example.test',
        'subject' => 'Hello',
        'text' => 'Hello',
    ]);

    Http::assertSent(
        fn(ClientRequest $request): bool => (
            $request->hasHeader('X-Correlation-ID', 'corr-shared')
            && $request->hasHeader('X-Parent-Request-ID', 'req-parent')
            && $request->header('X-Request-ID')[0] !== 'req-parent'
            && Str::isUuid($request->header('X-Request-ID')[0])
        ),
    );
});

it('keeps the v2 capture routes outside CSRF', function (): void {
    $response = postJson('/api/v2/capture/notes', ['note' => 'x'], ['Referer' => config('app.url')]);

    expect($response->status())->not->toBe(419);
});
