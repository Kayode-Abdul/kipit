<?php

use App\Models\ActivationKey;
use App\Models\Transaction;
use App\Services\PaystackActivationService;
use App\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    Mail::fake();
    config(['services.paystack.secret_key' => 'sk_test_unit']);
});

it('fulfills a successful subscription charge and is idempotent', function () {
    $random = (string) random_int(100000, 999999);
    $tenant = Tenant::create([
        'id' => 'paystack-shop-'.$random,
        'tenancy_db_name' => 'db_paystack_'.$random,
        'tenancy_email' => 'paystack'.$random.'@example.com',
    ]);

    $payload = [
        'reference' => 'KIPIT_TEST_'.$random,
        'amount' => 5000000,
        'currency' => 'NGN',
        'customer' => ['email' => 'buyer'.$random.'@example.com'],
        'metadata' => [
            'tenant_id' => $tenant->id,
            'type' => 'subscription_purchase',
            'duration_in_months' => 1,
        ],
    ];

    $service = app(PaystackActivationService::class);

    $first = $service->fulfillSuccessfulCharge($payload);
    expect($first['ok'])->toBeTrue()
        ->and($first['activation_key'])->not->toBeEmpty();

    expect(Transaction::query()->where('reference', $payload['reference'])->count())->toBe(1);
    expect(ActivationKey::query()->where('tenant_id', $tenant->id)->count())->toBe(1);

    $second = $service->fulfillSuccessfulCharge($payload);
    expect($second['ok'])->toBeTrue()
        ->and($second['message'])->toContain('already processed');

    expect(Transaction::query()->where('reference', $payload['reference'])->count())->toBe(1);
    expect(ActivationKey::query()->where('tenant_id', $tenant->id)->count())->toBe(1);
});

it('rejects charges without a reference', function () {
    $result = app(PaystackActivationService::class)->fulfillSuccessfulCharge([
        'amount' => 1000,
        'metadata' => ['type' => 'activation_key'],
    ]);

    expect($result['ok'])->toBeFalse()
        ->and($result['message'])->toContain('Missing payment reference');
});
