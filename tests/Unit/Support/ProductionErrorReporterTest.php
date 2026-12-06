<?php

use App\Support\ProductionErrorReporter;
use Illuminate\Support\Facades\Http;

it('fans out to the error webhook from ProductionErrorReporter', function () {
    config([
        'services.error_webhook_url' => 'https://hooks.example.test/kipit-prod',
        'sentry.dsn' => null,
    ]);

    Http::fake([
        'https://hooks.example.test/kipit-prod' => Http::response(['ok' => true], 200),
    ]);

    ProductionErrorReporter::report(new RuntimeException('prod-boom'));

    Http::assertSent(fn ($request) => $request->url() === 'https://hooks.example.test/kipit-prod'
        && $request['message'] === 'prod-boom');
});
