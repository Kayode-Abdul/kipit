<?php

use App\Tenant;
use Tests\RefreshDatabaseWithTenant;

uses(RefreshDatabaseWithTenant::class);

it('reports sync indexes for the current tenant connection', function () {
    $this->artisan('sync:doctor')
        ->expectsOutputToContain('Doctor OK')
        ->assertSuccessful();
});

it('can inspect a tenant by id via --tenant', function () {
    $tenant = Tenant::query()->first();
    expect($tenant)->not->toBeNull();

    $this->artisan('sync:doctor', ['--tenant' => $tenant->getTenantKey()])
        ->expectsOutputToContain('Doctor OK')
        ->expectsOutputToContain('tenant:'.$tenant->getTenantKey())
        ->assertSuccessful();
});