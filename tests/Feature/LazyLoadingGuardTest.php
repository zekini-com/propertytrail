<?php

declare(strict_types=1);

use App\Factories\PropertyWriteFactory;
use App\Models\Property;
use App\Support\Tenancy\CurrentOrganisation;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn() => resetTenant());

it('refuses a lazy load on a fetched collection outside production', function (): void {
    // One property each: the Free plan allows no more.
    foreach (['alpha', 'beta'] as $suffix) {
        app(CurrentOrganisation::class)->set(tenantUser($suffix)['organisation']->id);
        app(PropertyWriteFactory::class)->create(propertyPayload());
    }

    Property::withoutGlobalScopes()->get()->first()?->organisation;
})->throws(LazyLoadingViolationException::class);
