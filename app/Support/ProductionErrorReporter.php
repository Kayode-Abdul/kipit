<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Production error fan-out: Sentry (if configured) + optional JSON webhook.
 */
class ProductionErrorReporter
{
    public static function report(Throwable $e): void
    {
        self::reportToSentry($e);
        ErrorWebhook::notify($e);
    }

    protected static function reportToSentry(Throwable $e): void
    {
        $dsn = (string) config('sentry.dsn', env('SENTRY_LARAVEL_DSN', env('SENTRY_DSN', '')));
        if (trim($dsn) === '') {
            return;
        }

        try {
            if (function_exists('\\Sentry\\captureException')) {
                \Sentry\captureException($e);

                return;
            }

            if (app()->bound('sentry')) {
                app('sentry')->captureException($e);
            }
        } catch (Throwable $sentryError) {
            Log::debug('Sentry capture failed: '.$sentryError->getMessage());
        }
    }
}
