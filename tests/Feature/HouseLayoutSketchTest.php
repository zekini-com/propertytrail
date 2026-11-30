<?php

declare(strict_types=1);

use App\Contracts\Adapters\StorageAdapterInterface;
use App\Models\AreaRoom;
use App\Models\EvidenceLink;
use Illuminate\Http\UploadedFile;
use Tests\Support\FakeStorageAdapter;

use function Pest\Laravel\actingAs;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function (): void {
    resetTenant();
    ['organisation' => $this->organisation, 'user' => $this->user] = tenantUser('layout');
    app()->instance(StorageAdapterInterface::class, new FakeStorageAdapter());

    $this->staff = function () {
        $this->flushHeaders();

        return actingAs($this->user)->withHeader('X-Organisation-Id', (string) $this->organisation->id);
    };

    $property = ($this->staff)()
        ->postJson('/api/v1/properties', propertyPayload('Layout House'))
        ->assertCreated()
        ->json('data');
    $this->lease = ($this->staff)()
        ->postJson('/api/v1/properties/' . $property['id'] . '/leases', [
            'lease_reference' => 'LEASE-29',
            'tenant_name' => 'T. Tenant',
            'start_date' => '2026-01-01',
            'status' => 'active',
        ])
        ->assertCreated()
        ->json('data');
    $url = ($this->staff)()
        ->postJson('/api/v1/leases/' . $this->lease['id'] . '/capture-link', ['phase' => 'incoming'])
        ->assertCreated()
        ->json('data.url');
    $this->token = (string) parse_url((string) $url, PHP_URL_FRAGMENT);

    $this->tenant = function () {
        auth()->guard('web')->logout();
        auth()->forgetGuards();
        $this->flushSession();
        $this->flushHeaders();
        resetTenant();

        return $this->withHeaders(['X-Capture-Token' => $this->token, 'Accept' => 'application/json']);
    };

    $this->upload = fn(array $fields, int $width = 10) => ($this->tenant)()->post('/api/v1/capture/photos', [
        'file' => UploadedFile::fake()->image('p.jpg', $width, 10),
        ...$fields,
    ]);
});

it('keeps floor level, heading and tilt from the tenant and sketches the rooms by floor', function (): void {
    ($this->upload)([
        'room_key' => 'hall',
        'room_name' => 'Hall',
        'floor_level' => 0,
        'heading' => 90,
        'tilt' => -5,
    ])->assertCreated();
    ($this->upload)([
        'room_key' => 'bed',
        'room_name' => 'Bedroom',
        'floor_level' => 1,
        'adjoins_room_key' => 'hall',
    ], 11)->assertCreated();

    $hall = AreaRoom::query()->allOrganisations()->where('name', 'Hall')->firstOrFail();
    $bed = AreaRoom::query()->allOrganisations()->where('name', 'Bedroom')->firstOrFail();

    expect(EvidenceLink::query()->allOrganisations()->orderBy('id')->first()->capture_heading)->toBe(90);

    ($this->staff)()
        ->getJson('/api/v1/leases/' . $this->lease['id'] . '/layout')
        ->assertOk()
        ->assertJsonPath('data.approximate', true)
        ->assertJsonPath('data.floors.0.level', 0)
        ->assertJsonPath('data.floors.0.rooms.0.facing.0.heading', 90)
        ->assertJsonPath('data.floors.1.level', 1)
        ->assertJsonPath('data.joins.0.from', $bed->id)
        ->assertJsonPath('data.joins.0.to', $hall->id);
});

it('refuses a heading outside the compass', function (): void {
    ($this->upload)(['room_key' => 'hall', 'room_name' => 'Hall', 'heading' => 400])->assertUnprocessable();
});

it('lets staff and the tenant correct the floor and the joined room', function (): void {
    ($this->upload)(['room_key' => 'hall', 'room_name' => 'Hall'])->assertCreated();
    ($this->upload)(['room_key' => 'bed', 'room_name' => 'Bedroom'], 11)->assertCreated();
    $hall = AreaRoom::query()->allOrganisations()->where('name', 'Hall')->firstOrFail();
    $bed = AreaRoom::query()->allOrganisations()->where('name', 'Bedroom')->firstOrFail();

    ($this->staff)()
        ->putJson('/api/v1/leases/' . $this->lease['id'] . '/layout/rooms/' . $bed->id, [
            'floor_level' => 1,
            'adjoins_area_room_id' => $hall->id,
        ])
        ->assertOk()
        ->assertJsonPath('data.joins.0.to', $hall->id);

    ($this->tenant)()
        ->putJson('/api/v1/capture/layout/rooms/' . $bed->id, ['floor_level' => 2, 'adjoins_area_room_id' => null])
        ->assertOk()
        ->assertJsonPath('data.joins', []);

    expect($bed->refresh()->floor_level)->toBe(2);

    ($this->tenant)()->putJson('/api/v1/capture/layout/rooms/' . $bed->id, [
        'adjoins_area_room_id' => $bed->id,
    ])->assertUnprocessable();
});
