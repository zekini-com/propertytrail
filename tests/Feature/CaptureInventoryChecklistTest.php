<?php

declare(strict_types=1);

use App\Models\CaptureRecordItem;

use function Pest\Laravel\actingAs;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function (): void {
    resetTenant();
    ['organisation' => $this->organisation, 'user' => $this->user] = tenantUser('checklist');

    $this->staff = function () {
        $this->flushHeaders();

        return actingAs($this->user)->withHeader('X-Organisation-Id', (string) $this->organisation->id);
    };

    $property = ($this->staff)()
        ->postJson('/api/v1/properties', propertyPayload('Checklist House'))
        ->assertCreated()
        ->json('data');
    $lease = ($this->staff)()
        ->postJson('/api/v1/properties/' . $property['id'] . '/leases', [
            'lease_reference' => 'LEASE-52',
            'tenant_name' => 'Thandi Tenant',
            'start_date' => '2026-01-01',
            'status' => 'active',
        ])
        ->assertCreated()
        ->json('data');

    $roomId = ($this->staff)()
        ->postJson('/api/v1/properties/' . $property['id'] . '/rooms', ['name' => 'Kitchen', 'room_type' => 'kitchen'])
        ->assertCreated()
        ->json('data.id');
    $this->items = [];

    foreach ([
        ['Fridge', 1, $roomId],
        ['Kettle', 1, $roomId],
        ['Chairs', 4, null],
    ] as [$label, $quantity, $room]) {
        $this->items[$label] = ($this->staff)()
            ->postJson('/api/v1/properties/' . $property['id'] . '/inventory-items', [
                'label' => $label,
                'expected_quantity' => $quantity,
                'area_room_id' => $room,
            ])
            ->assertCreated()
            ->json('data.id');
    }

    $url = ($this->staff)()
        ->postJson('/api/v1/leases/' . $lease['id'] . '/capture-link', ['phase' => 'incoming'])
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
});

it('lists the baseline as one checklist per room with every item Present', function (): void {
    $rooms = ($this->tenant)()->getJson('/api/v1/capture/inventory-checklist')->assertOk()->json('data');

    expect($rooms)
        ->toHaveCount(2)
        ->and(collect($rooms)->pluck('room')->all())
        ->toEqualCanonicalizing(['General', 'Kitchen'])
        ->and(collect($rooms)->pluck('items')->flatten(1)->pluck('status')->unique()->all())
        ->toBe(['present']);
});

it('saves every item Present and Good, with the flagged ones Missing or Damaged', function (): void {
    ($this->tenant)()
        ->postJson('/api/v1/capture/inventory-checklist', [
            'flags' => [
                ['item_id' => $this->items['Fridge'], 'status' => 'damaged', 'note' => 'Dented door'],
                ['item_id' => $this->items['Kettle'], 'status' => 'missing'],
            ],
        ])
        ->assertCreated();

    expect(CaptureRecordItem::query()->allOrganisations()->count())->toBe(3);

    $statuses = collect(($this->tenant)()->getJson('/api/v1/capture/inventory-checklist')->json('data'))
        ->pluck('items')
        ->flatten(1)
        ->pluck('status', 'label');

    expect($statuses->all())->toEqualCanonicalizing([
        'Chairs' => 'present',
        'Fridge' => 'damaged',
        'Kettle' => 'missing',
    ]);

    $chairs = CaptureRecordItem::query()->allOrganisations()->where('label', 'Chairs')->sole();
    expect($chairs->condition)->toBe('good')->and($chairs->actual_quantity)->toBe(4);
});

it('refuses an unknown status', function (): void {
    ($this->tenant)()
        ->postJson('/api/v1/capture/inventory-checklist', [
            'flags' => [['item_id' => $this->items['Fridge'], 'status' => 'lost']],
        ])
        ->assertUnprocessable();
});
