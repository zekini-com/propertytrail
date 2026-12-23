<?php

declare(strict_types=1);

use App\Factories\UserWriteFactory;
use App\Models\AuditLog;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withHeader;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(fn() => resetTenant());

it('records immutable tenant audit entries for property writes', function (): void {
    ['organisation' => $organisation, 'user' => $user] = tenantUser('audit');

    $created = actingAs($user)
        ->withHeader('X-Organisation-Id', (string) $organisation->id)
        ->postJson('/api/v1/properties', propertyPayload('Audited House'))
        ->assertCreated()
        ->json('data');

    $logs = getJson('/api/v1/audit-logs')->assertOk()->assertJsonPath('data.0.event', 'created')->json('data');

    expect($logs)->not->toBeEmpty();
    expect(
        AuditLog::query()
            ->where('auditable_type', \App\Models\Property::class)
            ->exists(),
    )
        ->toBeTrue()
        ->and(AuditLog::query()->where('organisation_id', $organisation->id)->exists())
        ->toBeTrue()
        ->and(AuditLog::query()->where('actor_user_id', $user->id)->exists())
        ->toBeTrue();
});

it('refuses the audit log to a member who is not an admin', function (): void {
    ['organisation' => $organisation] = tenantUser('audit-member');
    $users = app(UserWriteFactory::class);
    $member = $users->create([
        'name' => 'Member',
        'email' => 'audit-member@example.test',
        'password' => 'password',
    ]);
    $users->attachToOrganisation($member, $organisation, 'property_manager');

    actingAs($member)
        ->withHeader('X-Organisation-Id', (string) $organisation->id)
        ->getJson('/api/v1/audit-logs')
        ->assertForbidden();
});

it('redacts the audit log as the history view does', function (): void {
    ['organisation' => $organisation, 'user' => $user] = tenantUser('audit-redact');
    AuditLog::query()->create([
        'organisation_id' => $organisation->id,
        'actor_user_id' => $user->id,
        'auditable_type' => \App\Models\Property::class,
        'auditable_id' => 1,
        'event' => 'updated',
        'new_values' => ['name' => 'Kept', 'token_hash' => 'hidden-hash', 'storage_path' => 'hidden/path'],
    ]);

    actingAs($user)
        ->withHeader('X-Organisation-Id', (string) $organisation->id)
        ->getJson('/api/v1/audit-logs')
        ->assertOk()
        ->assertJsonPath('data.0.subject_type', 'Property')
        ->assertJsonPath('data.0.new_values', ['name' => 'Kept']);
});
