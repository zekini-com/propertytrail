<?php

declare(strict_types=1);

use App\Support\Legal;

use function Pest\Laravel\get;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(fn() => resetTenant());

it('publishes the current terms from the repository document', function (): void {
    $terms = (string) file_get_contents(base_path(Legal::TERMS_FILE));

    expect($terms)->toContain(Legal::TERMS_VERSION)->and(config('app.terms_version'))->toBe(Legal::TERMS_VERSION);

    get('/terms')
        ->assertOk()
        ->assertSee('PropertyTrail Terms of Service')
        ->assertSee(Legal::TERMS_VERSION)
        ->assertHeader('Content-Type', 'text/html; charset=utf-8');
});
