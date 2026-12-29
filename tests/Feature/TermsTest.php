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

it('carries the approved no competing use clause word for word', function (): void {
    $clause =
        'You may not use the service, including its API, MCP server, connectors, integrations or exports, to build, '
        . 'train or improve a product or service that competes with it, or to extract data in order to move other '
        . 'customers or users to a competing product, unless we agree in writing. This does not limit your right to '
        . 'export your own data.';

    get('/terms')->assertOk()->assertSee('<strong>No competing use.</strong> ' . $clause, false);
});

it('keeps every superseded terms version retrievable', function (string $version): void {
    $text = (string) file_get_contents(resource_path("legal/terms/{$version}.md"));

    expect($text)->toContain("version {$version}")->and($version)->not->toBe(Legal::TERMS_VERSION);
})->with(['1.0-2026-11-23']);
