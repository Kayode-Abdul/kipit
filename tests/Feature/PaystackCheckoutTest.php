<?php

use App\Http\Controllers\PaystackController;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanPrice;
use App\Models\Tenants\User as TenantUser;
use App\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('does not leak exception file paths when checkout crashes', function () {
    config(['services.paystack.secret_key' => 'sk_test_checkout']);

    Http::fake(function () {
        throw new RuntimeException('simulated upstream failure in /secret/PaystackController.php:999');
    });

    $random = (string) random_int(100000, 999999);
    $tenant = Tenant::create([
        'id' => 'checkout-shop-'.$random,
        'tenancy_db_name' => 'db_checkout_'.$random,
        'tenancy_email' => 'checkout'.$random.'@example.com',
    ]);

    tenancy()->initialize($tenant);

    $user = new TenantUser([
        'name' => 'Owner',
        'email' => 'owner'.$random.'@example.com',
    ]);

    $plan = SubscriptionPlan::query()->create([
        'name' => 'Pro',
        'duration_in_months' => 1,
        'is_published' => true,
    ]);

    SubscriptionPlanPrice::query()->create([
        'subscription_plan_id' => $plan->id,
        'currency_code' => 'NGN',
        'price' => 50000,
    ]);

    $request = Request::create('/member/paystack/checkout?plan_id='.$plan->id, 'GET');
    $request->setUserResolver(fn () => $user);

    $response = app(PaystackController::class)->checkout($request);

    expect($response->getStatusCode())->toBe(302)
        ->and($response->headers->get('Location'))->toContain('/member/activation');

    $content = (string) $response->getContent();
    expect($content)->not->toContain('PaystackController.php')
        ->and($content)->not->toContain('simulated upstream failure')
        ->and($content)->not->toContain(':999');

    tenancy()->end();
});
