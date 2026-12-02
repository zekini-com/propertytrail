<?php

declare(strict_types=1);

use App\Models\PropertyInventoryItem;

use function Pest\Laravel\actingAs;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function (): void {
    resetTenant();
    ['organisation' => $this->organisation, 'user' => $this->user] = tenantUser('baseline');
    $this->client = fn() => actingAs($this->user)->withHeader('X-Organisation-Id', (string) $this->organisation->id);
    $this->property = ($this->client)()
        ->postJson('/api/v1/properties', propertyPayload('Baseline House'))
        ->assertCreated()
        ->json('data');
});

it('keeps a reusable inventory baseline per property, by room', function (): void {
    $propertyId = $this->property['id'];
    $roomId = ($this->client)()->postJson("/api/v1/properties/{$propertyId}/rooms", [
        'name' => 'Kitchen',
        'room_type' => 'kitchen',
    ])->assertCreated()->json('data.id');

    $itemId = ($this->client)()->postJson("/api/v1/properties/{$propertyId}/inventory-items", [
        'label' => 'Fridge',
        'area_room_id' => $roomId,
    ])->assertCreated()->assertJsonPath('data.expected_quantity', 1)->json('data.id');

    ($this->client)()
        ->getJson("/api/v1/properties/{$propertyId}/inventory-items")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.label', 'Fridge');

    ($this->client)()->deleteJson("/api/v1/properties/{$propertyId}/inventory-items/{$itemId}")->assertNoContent();
    expect(PropertyInventoryItem::query()->count())->toBe(0);
});

it('refuses a baseline item without a label and hides another organisation property', function (): void {
    ($this->client)()->postJson("/api/v1/properties/{$this->property['id']}/inventory-items", [
        'label' => '',
    ])->assertUnprocessable();

    ['organisation' => $other, 'user' => $stranger] = tenantUser('baseline-other');
    actingAs($stranger)
        ->withHeader('X-Organisation-Id', (string) $other->id)
        ->getJson("/api/v1/properties/{$this->property['id']}/inventory-items")
        ->assertNotFound();
});
