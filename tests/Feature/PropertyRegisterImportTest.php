<?php

declare(strict_types=1);

use App\Models\Lease;
use App\Models\Property;
use App\Models\RegisterLink;
use App\Models\RegisterTenant;
use App\Models\Site;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

use function Pest\Laravel\actingAs;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * A complete snapshot in the shape of contract 1.0.0, with whatever a test overrides.
 *
 * @param array<string, mixed> $overrides
 * @return array<string, mixed>
 */
function registerBody(array $overrides = []): array
{
    $data = [
        'complete' => true,
        'as_of' => '2026-11-30',
        'company' => ['id' => 7, 'name' => 'Acme Property (Pty) Ltd'],
        'properties' => [[
            'id' => 11,
            'name' => 'Oak Court',
            'address' => '1 Oak Street',
            'erf_number' => '123',
            'title_deed_number' => null,
            'registered_owners' => null,
            'third_party_owner_id' => null,
            'floor_area_sqm' => null,
            'is_active' => true,
        ]],
        'units' => [
            [
                'id' => 21,
                'property_id' => 11,
                'name' => 'Unit 1',
                'kind' => 'unit',
                'floor_area_sqm' => null,
                'share_percent' => null,
                'is_active' => true,
            ],
            [
                'id' => 22,
                'property_id' => 11,
                'name' => 'Shared',
                'kind' => 'common_area',
                'floor_area_sqm' => null,
                'share_percent' => null,
                'is_active' => true,
            ],
        ],
        'leases' => [
            ['id' => 31, 'unit_id' => 21, 'tenant_id' => 41, 'start_date' => '2026-01-01', 'end_date' => null],
            ['id' => 32, 'unit_id' => 21, 'tenant_id' => 42, 'start_date' => '2024-01-01', 'end_date' => '2025-12-31'],
        ],
        'tenants_included' => true,
        'tenants' => [['id' => 41, 'name' => 'T. Tenant', 'email' => 't@example.test', 'phone' => '+27821234567']],
        'counts' => ['properties' => 1, 'units' => 2, 'leases' => 2, 'tenants' => 1],
    ];

    return [
        'meta' => [
            'request_id' => 'r1',
            'service' => 'accounting',
            'api_version' => 'v1',
            'timestamp' => '2026-11-30T10:00:00Z',
        ],
        'request' => ['payload' => []],
        'data' => [...$data, ...$overrides],
        'error' => null,
    ];
}

beforeEach(function (): void {
    Cache::flush();
    Sleep::fake();
    resetTenant();
    ['organisation' => $this->organisation, 'user' => $this->user] = tenantUser('register');
    config([
        'services.accounting.url' => 'https://accounting.test',
        'services.accounting.register_clients' => [[
            'organisation_id' => $this->organisation->id,
            'company_id' => 7,
            'client_id' => 'client-7',
            'client_secret' => 'secret-7',
        ]],
    ]);

    $this->register = registerBody();
    $this->status = 200;
    $this->token = static fn() => Http::response(['access_token' => 'tok-7']);
    Http::fake([
        'accounting.test/oauth/token' => fn() => ($this->token)(),
        'accounting.test/api/v1/machine/property-register' => fn() => Http::response($this->register, $this->status),
    ]);

    $this->pull = fn() => $this->artisan('register:import');
    $this->tenants = fn() => RegisterTenant::query()->allOrganisations()->orderBy('record_id')->get();
});

it('brings in the structure, the tenant and the current lease, and nothing else', function (): void {
    ($this->pull)()->assertSuccessful();

    $site = Site::query()->allOrganisations()->sole();
    $unit = Property::query()->allOrganisations()->sole();
    $lease = Lease::query()->allOrganisations()->sole();

    expect($site->name)
        ->toBe('Oak Court')
        ->and($unit->name)
        ->toBe('Unit 1')
        ->and($unit->site_id)
        ->toBe($site->id)
        ->and($unit->organisation_id)
        ->toBe($this->organisation->id)
        ->and($unit->owning_entity_name)
        ->toBe('Acme Property (Pty) Ltd')
        ->and($lease->property_id)
        ->toBe($unit->id)
        ->and($lease->tenant_name)
        ->toBe('T. Tenant')
        ->and($lease->status)
        ->toBe('active')
        ->and(($this->tenants)()->sole()->email)
        ->toBe('t@example.test')
        ->and(($this->tenants)()->sole()->phone)
        ->toBe('+27821234567');

    // The common area and the ended lease are not imported.
    expect(Property::query()->allOrganisations()->count())
        ->toBe(1)
        ->and(Lease::query()->allOrganisations()->count())
        ->toBe(1);

    Http::assertSent(
        static fn(Request $request): bool => (
            $request->url() === 'https://accounting.test/oauth/token'
            && $request['client_id'] === 'client-7'
            && $request['grant_type'] === 'client_credentials'
        ),
    );
    Http::assertSent(
        static fn(Request $request): bool => (
            $request->hasHeader('Authorization', 'Bearer tok-7')
            && $request->method() === 'GET'
        ),
    );
});

it('imports the same register again without duplicating anything', function (): void {
    ($this->pull)()->assertSuccessful();
    ($this->pull)()->assertSuccessful();

    expect(Site::query()->allOrganisations()->count())
        ->toBe(1)
        ->and(Property::query()->allOrganisations()->count())
        ->toBe(1)
        ->and(Lease::query()->allOrganisations()->count())
        ->toBe(1)
        ->and(RegisterLink::query()->allOrganisations()->count())
        ->toBe(3);
});

it('removes a tenant\'s email and phone when they leave the list, and marks the lease gone without deleting it', function (): void {
    ($this->pull)()->assertSuccessful();

    $this->register = registerBody([
        'leases' => [],
        'tenants' => [],
        'counts' => ['properties' => 1, 'units' => 2, 'leases' => 0, 'tenants' => 0],
    ]);
    ($this->pull)()->assertSuccessful();

    $tenant = ($this->tenants)()->sole();
    $lease = RegisterLink::query()->allOrganisations()->where('record_type', 'lease')->sole();

    expect($tenant->email)
        ->toBeNull()
        ->and($tenant->phone)
        ->toBeNull()
        ->and($tenant->gone_at)
        ->not->toBeNull()->and($tenant->name)->toBe('T. Tenant')->and($lease->gone_at)
        ->not->toBeNull()->and(Lease::query()->allOrganisations()->count())->toBe(1);
});

it('keeps the tenants it holds when the register does not share tenants this time', function (): void {
    ($this->pull)()->assertSuccessful();

    $this->register = registerBody([
        'tenants_included' => false,
        'tenants' => null,
        'counts' => ['properties' => 1, 'units' => 2, 'leases' => 2, 'tenants' => null],
    ]);
    ($this->pull)()->assertSuccessful();

    expect(($this->tenants)()->sole()->email)
        ->toBe('t@example.test')
        ->and(($this->tenants)()->sole()->gone_at)
        ->toBeNull();
});

it('marks nothing gone after a pull that is not a complete snapshot', function (): void {
    ($this->pull)()->assertSuccessful();

    $incomplete = [
        'not complete' => registerBody([
            'complete' => false,
            'properties' => [],
            'units' => [],
            'leases' => [],
            'tenants' => [],
            'counts' => ['properties' => 0, 'units' => 0, 'leases' => 0, 'tenants' => 0],
        ]),
        'count mismatch' => registerBody(['counts' => [
            'properties' => 5,
            'units' => 2,
            'leases' => 2,
            'tenants' => 1,
        ]]),
        'another company' => registerBody(['company' => ['id' => 99, 'name' => 'Other'], 'properties' => []]),
        'an error body' => [...registerBody(), 'data' => null, 'error' => ['code' => 'SERVER_ERROR', 'message' => 'x']],
    ];

    foreach ($incomplete as $body) {
        $this->register = $body;
        ($this->pull)()->assertFailed();
    }

    $this->status = 500;
    ($this->pull)()->assertFailed();

    expect(RegisterLink::query()->allOrganisations()->whereNotNull('gone_at')->count())
        ->toBe(0)
        ->and(($this->tenants)()->sole()->email)
        ->toBe('t@example.test');
});

it('does not rename a unit entered by hand, and links it instead of duplicating it', function (): void {
    $hand = Property::query()
        ->allOrganisations()
        ->create([
            'organisation_id' => $this->organisation->id,
            'name' => 'Flat One, my name',
        ]);
    RegisterLink::query()
        ->allOrganisations()
        ->create([
            'organisation_id' => $this->organisation->id,
            'company_id' => 7,
            'record_type' => 'unit',
            'record_id' => 21,
            'local_id' => $hand->id,
            'origin' => 'manual',
        ]);

    ($this->pull)()->assertSuccessful();

    expect(Property::query()->allOrganisations()->count())
        ->toBe(1)
        ->and($hand->refresh()->name)
        ->toBe('Flat One, my name')
        ->and(Lease::query()->allOrganisations()->sole()->property_id)
        ->toBe($hand->id);
});

it('links a property entered by hand through the API, once, and only for a company the organisation imports from', function (): void {
    $property = actingAs($this->user)
        ->withHeader('X-Organisation-Id', (string) $this->organisation->id)
        ->postJson('/api/v1/properties', propertyPayload('Hand House'))
        ->assertCreated()
        ->json('data');
    $url = '/api/v1/properties/' . $property['id'] . '/register-link';

    $this->postJson($url, ['company_id' => 99, 'unit_id' => 21])->assertUnprocessable();
    $this->postJson($url, ['company_id' => 7, 'unit_id' => 21])->assertCreated();
    $this->postJson($url, ['company_id' => 7, 'unit_id' => 22])->assertUnprocessable();

    $link = RegisterLink::query()->allOrganisations()->sole();

    expect($link->origin)->toBe('manual')->and($link->local_id)->toBe($property['id']);
});

it('reports a failing company and still succeeds for the others', function (): void {
    config([
        'services.accounting.register_clients' => [
            [
                'organisation_id' => $this->organisation->id,
                'company_id' => 99,
                'client_id' => 'client-99',
                'client_secret' => 's',
            ],
            ...config('services.accounting.register_clients'),
        ],
    ]);

    ($this->pull)()->assertFailed();

    expect(Property::query()->allOrganisations()->count())->toBe(1);
});

it('tries again when the token request times out or the server errors, and imports', function (): void {
    $attempts = 0;
    $this->token = static function () use (&$attempts) {
        $attempts++;

        return match ($attempts) {
            1 => throw new ConnectionException('cURL error 28: Operation timed out'),
            2 => Http::response(null, 503),
            default => Http::response(['access_token' => 'tok-7']),
        };
    };

    ($this->pull)()->assertSuccessful();

    expect($attempts)->toBe(3)->and(Property::query()->allOrganisations()->count())->toBe(1);
});

it('does not repeat a refused token request, and logs why the company failed without its secret', function (): void {
    Log::spy();
    $attempts = 0;
    $this->token = static function () use (&$attempts) {
        $attempts++;

        return Http::response(['error' => 'invalid_client'], 401);
    };

    ($this->pull)()->assertFailed();

    expect($attempts)->toBe(1);
    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(
            static fn(string $message, array $context): bool => (
                $context['company_id'] === 7
                && str_contains($context['error'], 'HTTP 401')
                && !str_contains((string) json_encode($context), 'secret-7')
            ),
        );
});
