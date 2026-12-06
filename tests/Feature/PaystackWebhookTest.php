<?php

use App\Models\ActivationKey;
use App\Models\Transaction;
use App\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    Mail::fake();
    config(['services.paystack.secret_key' => 'sk_test_webhook']);
});

function paystackSignedPayload(array $event): array
{
    $body = json_encode($event, JSON_THROW_ON_ERROR);
    $signature = hash_hmac('sha512', $body, 'sk_test_webhook');

    return [$body, $signature];
}

it('rejects webhooks with invalid signatures on both endpoints', function (string $uri) {
    [$body] = paystackSignedPayload(['event' => 'charge.success', 'data' => []]);

    $this->call(
        'POST',
        $uri,
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => 'bad-signature',
        ],
        $body
    )->assertStatus(401);
})->with([
    '/paystack/webhook',
    '/api/webhooks/paystack',
]);

it('fulfills charge.success through the canonical webhook', function () {
    $random = (string) random_int(100000, 999999);
    $tenant = Tenant::create([
        'id' => 'hook-shop-'.$random,
        'tenancy_db_name' => 'db_hook_'.$random,
        'tenancy_email' => 'hook'.$random.'@example.com',
    ]);

    $event = [
        'event' => 'charge.success',
        'data' => [
            'reference' => 'KIPIT_HOOK_'.$random,
            'amount' => 2500000,
            'currency' => 'NGN',
            'customer' => ['email' => 'hookbuyer'.$random.'@example.com'],
            'metadata' => [
                'tenant_id' => $tenant->id,
                'type' => 'subscription_purchase',
                'duration_in_months' => 2,
            ],
        ],
    ];

    [$body, $signature] = paystackSignedPayload($event);

    $this->call(
        'POST',
        '/paystack/webhook',
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => $signature,
        ],
        $body
    )->assertOk()->assertJson(['status' => 'success']);

    expect(Transaction::query()->where('reference', 'KIPIT_HOOK_'.$random)->exists())->toBeTrue();
    expect(ActivationKey::query()->where('tenant_id', $tenant->id)->count())->toBe(1);
});

it('uses the same fulfillment path on the legacy api webhook url', function () {
    $random = (string) random_int(100000, 999999);
    $tenant = Tenant::create([
        'id' => 'legacy-shop-'.$random,
        'tenancy_db_name' => 'db_legacy_'.$random,
        'tenancy_email' => 'legacy'.$random.'@example.com',
    ]);

    $event = [
        'event' => 'charge.success',
        'data' => [
            'reference' => 'KIPIT_LEGACY_'.$random,
            'amount' => 1000000,
            'currency' => 'NGN',
            'customer' => ['email' => 'legacybuyer'.$random.'@example.com'],
            'metadata' => [
                'tenant_id' => $tenant->id,
                'type' => 'subscription_purchase',
                'duration_in_months' => 1,
            ],
        ],
    ];

    [$body, $signature] = paystackSignedPayload($event);

    $this->call(
        'POST',
        '/api/webhooks/paystack',
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => $signature,
        ],
        $body
    )->assertOk();

    expect(Transaction::query()->where('reference', 'KIPIT_LEGACY_'.$random)->exists())->toBeTrue();
    expect(ActivationKey::query()->where('tenant_id', $tenant->id)->count())->toBe(1);
});
