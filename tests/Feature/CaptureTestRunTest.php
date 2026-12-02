<?php

declare(strict_types=1);

use App\Models\CaptureLink;
use App\Models\Lease;

use function Pest\Laravel\actingAs;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function (): void {
    resetTenant();
    ['organisation' => $organisation, 'user' => $user] = tenantUser('test-run');
    $staff = fn() => actingAs($user)->withHeader('X-Organisation-Id', (string) $organisation->id);
    $property = $staff()->postJson('/api/v1/properties', propertyPayload('Test House'))->assertCreated()->json('data');

    $this->lease = $staff()
        ->postJson('/api/v1/properties/' . $property['id'] . '/leases', [
            'lease_reference' => 'TEST-LEASE',
            'tenant_name' => 'T. Tenant',
            'start_date' => '2026-01-01',
            'status' => 'active',
        ])
        ->assertCreated()
        ->json('data');
});

it('starts each test run on a fresh copy of the lease and ends the previous copy', function (): void {
    config(['app.capture_test_leases' => [$this->lease['id']]]);

    $this->artisan('capture:test-run', ['lease' => $this->lease['id']])->assertSuccessful();
    $this->travel(2)->seconds();
    $this->artisan('capture:test-run', ['lease' => $this->lease['id']])->assertSuccessful();

    $copies = Lease::query()
        ->withoutGlobalScopes()
        ->where('lease_reference', 'like', 'TEST-LEASE-TEST-%')
        ->orderBy('id')
        ->get();

    expect($copies)
        ->toHaveCount(2)
        ->and($copies->pluck('status')->all())
        ->toBe([Lease::STATUS_ENDED, 'active'])
        ->and($copies->last()->tenant_name)
        ->toBe('T. Tenant')
        ->and(CaptureLink::query()->withoutGlobalScopes()->whereNull('revoked_at')->pluck('lease_id')->all())
        ->toBe([$copies->last()->id])
        ->and(Lease::query()->withoutGlobalScopes()->find($this->lease['id'])->status)
        ->toBe('active');
});

it('refuses a lease that is not listed as a test lease', function (): void {
    config(['app.capture_test_leases' => []]);

    $this->artisan('capture:test-run', ['lease' => $this->lease['id']])->assertFailed();

    expect(Lease::query()->withoutGlobalScopes()->count())->toBe(1);
});
