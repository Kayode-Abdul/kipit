<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\PaystackController;
use App\Services\PaystackActivationService;
use Illuminate\Http\Request;

/**
 * Legacy API webhook URL kept for existing Paystack dashboard configs.
 * Delegates to the same verification + fulfillment path as /paystack/webhook.
 */
class PaystackWebhookController extends Controller
{
    public function handle(Request $request, PaystackActivationService $activationService)
    {
        return app(PaystackController::class)->webhook($request, $activationService);
    }
}
