<?php

use App\Helpers\DesktopHelper;
use App\Services\DesktopProvisionService;
use Illuminate\Support\Facades\Http;
use Tests\RefreshDatabaseWithTenant;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    DesktopHelper::clearProvisionCheckpoint();
});

afterEach(function () {
    DesktopHelper::clearProvisionCheckpoint();
});

it('stores and clears a durable provision checkpoint file', function () {
    DesktopHelper::storeProvisionCheckpoint([
        'server_url' => 'https://example.test',
        'table' => 'members',
        'after_id' => 1500,
        'counts' => ['members' => 1500],
    ]);

    $checkpoint = DesktopHelper::getProvisionCheckpoint();

    expect($checkpoint)->toBeArray()
        ->and($checkpoint['table'])->toBe('members')
        ->and($checkpoint['after_id'])->toBe(1500)
        ->and($checkpoint['server_url'])->toBe('https://example.test');

    DesktopHelper::clearProvisionCheckpoint();
    expect(DesktopHelper::getProvisionCheckpoint())->toBeNull();
});

it('saves a checkpoint when provision chunk download fails and resumes afterward', function () {
    $server = 'https://provision.test';
    $requests = [];

    Http::fake(function ($request) use (&$requests, $server) {
        $requests[] = $request->url();
        $url = $request->url();

        if (! str_contains($url, 'table=')) {
            return Http::response([
                'success' => true,
                'data' => [
                    'mode' => 'paginated',
                    'tables' => ['members'],
                    'features' => [],
                    'settings' => [],
                ],
            ], 200);
        }

        parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
        $afterId = (int) ($query['after_id'] ?? 0);

        // Fail the first data chunk once so a checkpoint is written.
        static $failedOnce = false;
        if ($afterId === 0 && ! $failedOnce) {
            $failedOnce = true;

            return Http::response([
                'success' => false,
                'message' => 'temporary outage',
            ], 503);
        }

        return Http::response([
            'success' => true,
            'data' => [
                'records' => [],
                'has_more' => false,
                'next_after_id' => $afterId,
            ],
        ], 200);
    });

    $service = app(DesktopProvisionService::class);

    $first = $service->downloadTenantData($server, 'token');
    expect($first['success'])->toBeFalse()
        ->and($first['resumable'] ?? false)->toBeTrue();

    $checkpoint = DesktopHelper::getProvisionCheckpoint();
    expect($checkpoint)->toBeArray()
        ->and($checkpoint['table'])->toBe('members')
        ->and($checkpoint['server_url'])->toBe($server);

    $second = $service->downloadTenantData($server, 'token');
    expect($second['success'])->toBeTrue()
        ->and(DesktopHelper::getProvisionCheckpoint())->toBeNull();
});
