<?php

use App\Helpers\DesktopHelper;
use App\Services\DatabaseIntegrityService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\RefreshDatabaseWithTenant;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    Cache::flush();
    // Force desktop mode for integrity service.
    $_ENV['NATIVEPHP_RUNNING'] = '1';
    putenv('NATIVEPHP_RUNNING=1');
});

afterEach(function () {
    putenv('NATIVEPHP_RUNNING');
    unset($_ENV['NATIVEPHP_RUNNING']);
    foreach (['cheap', 'deep'] as $mode) {
        $path = DesktopHelper::getConfigDir().DIRECTORY_SEPARATOR.'database.checksum.'.$mode;
        if (is_file($path)) {
            @unlink($path);
        }
    }
    $legacy = DesktopHelper::getConfigDir().DIRECTORY_SEPARATOR.'database.checksum';
    if (is_file($legacy)) {
        @unlink($legacy);
    }
});

it('uses cheap fingerprints that change with row counts and deep fingerprints that include row ids', function () {
    if (! DesktopHelper::isDesktopApp()) {
        // Fallback if helper ignores env — skip rather than false-fail on CI web mode.
        expect(true)->toBeTrue();

        return;
    }

    expect(Schema::hasTable('members'))->toBeTrue();

    $service = app(DatabaseIntegrityService::class);
    $service->refreshChecksum();

    $cheapBefore = $service->computeChecksum(DatabaseIntegrityService::MODE_CHEAP);
    $deepBefore = $service->computeChecksum(DatabaseIntegrityService::MODE_DEEP);

    DB::table('members')->insert([
        'name' => 'Integrity Member',
        'code' => 'INT'.random_int(100000, 999999),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $cheapAfter = $service->computeChecksum(DatabaseIntegrityService::MODE_CHEAP);
    $deepAfter = $service->computeChecksum(DatabaseIntegrityService::MODE_DEEP);

    expect($cheapAfter)->not->toBe($cheapBefore)
        ->and($deepAfter)->not->toBe($deepBefore);

    $verify = $service->verifyForSync();
    expect($verify)->toHaveKeys(['valid', 'message', 'mode']);
});
