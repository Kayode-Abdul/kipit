<?php

use App\Support\ErrorWebhook;
use Illuminate\Support\Facades\Http;

it('posts exception details to ERROR_WEBHOOK_URL when configured', function () {
    config(['services.error_webhook_url' => 'https://hooks.example.test/kipit']);

    Http::fake([
        'https://hooks.example.test/kipit' => Http::response(['ok' => true], 200),
    ]);

    ErrorWebhook::notify(new RuntimeException('boom-from-test'));

    Http::assertSent(function ($request) {
        return $request->url() === 'https://hooks.example.test/kipit'
            && $request['message'] === 'boom-from-test'
            && $request['class'] === RuntimeException::class;
    });
});

it('no-ops when error webhook url is empty', function () {
    config(['services.error_webhook_url' => '']);
    Http::fake();

    ErrorWebhook::notify(new RuntimeException('ignored'));

    Http::assertNothingSent();
});
