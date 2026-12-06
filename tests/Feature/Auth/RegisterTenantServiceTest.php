<?php

use App\Notifications\DomainCreated;
use App\Services\RegisterTenant;
use App\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['tenancy.central_domains' => ['localhost.com']]);

    foreach ([
        'kipit_newshop',
        'kipit_reused-shop',
        'kipit_broken-shop',
        'kipit_shop-one',
        'kipit_shop-two',
    ] as $db) {
        $path = database_path($db);
        if (is_file($path)) {
            @unlink($path);
        }
    }
});

function registrationPayload(string $name = 'newshop', string $email = 'owner@example.com'): array
{
    return [
        'name' => $name,
        'domain' => $name.'.localhost.com',
        'email' => $email,
        'password' => 'password123',
        'full_name' => 'Shop Owner',
        'shop_name' => 'New Shop',
        'business_type' => 'retail',
    ];
}

it('creates a shop and sends the registration email', function () {
    Notification::fake();

    $tenant = app(RegisterTenant::class)->create(registrationPayload());

    expect($tenant->id)->toBe('newshop')
        ->and($tenant->tenancy_email)->toBe('owner@example.com');

    $tenant->run(function () {
        expect(Schema::hasTable('users'))->toBeTrue();
        $this->assertDatabaseHas('users', [
            'email' => 'owner@example.com',
            'is_owner' => true,
        ]);
    });

    Notification::assertSentOnDemand(DomainCreated::class);
});

it('rolls back incomplete tenants so the same email can register again', function () {
    Notification::fake();

    $tenant = Tenant::create([
        'id' => 'broken-shop',
        'tenancy_db_name' => 'kipit_broken-shop',
        'tenancy_db_connection' => 'sqlite',
        'tenancy_email' => 'reuse@example.com',
    ]);

    $method = new ReflectionMethod(RegisterTenant::class, 'rollbackFailedTenant');
    $method->setAccessible(true);
    $method->invoke(app(RegisterTenant::class), $tenant);

    expect(Tenant::find('broken-shop'))->toBeNull();

    $created = app(RegisterTenant::class)->create(registrationPayload('reused-shop', 'reuse@example.com'));
    expect($created->id)->toBe('reused-shop');
});

it('blocks free-trial registration after the per-email shop limit', function () {
    Notification::fake();
    \App\Models\SystemSetting::set('free_trial_max_shops', 1);

    app(RegisterTenant::class)->create(registrationPayload('shop-one', 'limit@example.com'));

    expect(fn () => app(RegisterTenant::class)->create(registrationPayload('shop-two', 'limit@example.com')))
        ->toThrow(RuntimeException::class);
});
