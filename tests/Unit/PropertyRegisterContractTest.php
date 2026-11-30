<?php

use Symfony\Component\Yaml\Yaml;

beforeEach(function (): void {
    $this->contract = Yaml::parseFile(dirname(__DIR__, 2) . '/docs/contracts/property-register.openapi.yaml');
});

it('is the agreed 1.0.0 read-only property register contract', function (): void {
    expect($this->contract['openapi'])
        ->toBe('3.1.0')
        ->and($this->contract['info']['version'])
        ->toBe('1.0.0')
        ->and(array_keys($this->contract['paths']))
        ->toBe(['/property-register'])
        ->and(array_keys($this->contract['paths']['/property-register']))
        ->toBe(['get']);
});

it('carries no money fields', function (): void {
    $schemas = $this->contract['components']['schemas'];

    foreach (['Property', 'Unit', 'Lease', 'Tenant'] as $schema) {
        foreach (array_keys($schemas[$schema]['properties']) as $field) {
            expect($field)->not->toMatch('/amount|rent|deposit|balance|price/');
        }
    }
});

it('keeps tenants nullable so absent is not the same as empty', function (): void {
    $register = $this->contract['components']['schemas']['PropertyRegister'];

    expect($register['properties']['tenants']['type'])
        ->toBe(['array', 'null'])
        ->and($register['properties']['counts']['properties']['tenants']['type'])
        ->toBe(['integer', 'null'])
        ->and($register['required'])
        ->toContain('tenants_included', 'tenants', 'complete', 'counts');
});

it('gives leases no status and keys tenants on contact fields we may cache', function (): void {
    $schemas = $this->contract['components']['schemas'];

    expect($schemas['Lease']['properties'])
        ->not
        ->toHaveKey('status')
        ->and(array_keys($schemas['Tenant']['properties']))
        ->toBe(['id', 'name', 'email', 'phone']);
});
