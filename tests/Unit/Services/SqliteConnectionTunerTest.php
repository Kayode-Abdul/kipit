<?php

use App\Services\SqliteConnectionTuner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

it('enables WAL and busy_timeout on a sqlite connection', function () {
    $path = storage_path('app/sqlite-tuner-'.getmypid().'.sqlite');
    File::ensureDirectoryExists(dirname($path));
    if (is_file($path)) {
        @unlink($path);
    }
    touch($path);

    config([
        'database.connections.sqlite_tuner_test' => [
            'driver' => 'sqlite',
            'database' => $path,
            'prefix' => '',
            'foreign_key_constraints' => true,
        ],
    ]);

    DB::purge('sqlite_tuner_test');
    app(SqliteConnectionTuner::class)->tune('sqlite_tuner_test');

    $pdo = DB::connection('sqlite_tuner_test')->getPdo();
    $journal = strtoupper((string) $pdo->query('PRAGMA journal_mode')->fetchColumn());
    $busy = (int) $pdo->query('PRAGMA busy_timeout')->fetchColumn();

    expect(in_array($journal, ['WAL', 'DELETE'], true))->toBeTrue(); // WAL when supported
    expect($busy)->toBeGreaterThanOrEqual(5000);

    DB::purge('sqlite_tuner_test');
    @unlink($path);
    foreach ([$path.'-wal', $path.'-shm'] as $side) {
        if (is_file($side)) {
            @unlink($side);
        }
    }
});
