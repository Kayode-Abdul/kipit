<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class ErrorWebhook
{
    public static function notify(Throwable $e): void
    {
        $url = (string) config('services.error_webhook_url', env('ERROR_WEBHOOK_URL', ''));
        if (trim($url) === '') {
            return;
        }

        try {
            Http::timeout(3)
                ->connectTimeout(2)
                ->asJson()
                ->post($url, [
                    'app' => config('app.name', 'Kipit POS'),
                    'env' => config('app.env'),
                    'message' => $e->getMessage(),
                    'class' => $e::class,
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                    'at' => now()->toIso8601String(),
                ]);
        } catch (Throwable $notifyError) {
            Log::debug('Error webhook notify failed: '.$notifyError->getMessage());
        }
    }
}
