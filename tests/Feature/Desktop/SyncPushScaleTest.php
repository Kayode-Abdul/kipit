<?php

use App\Console\Commands\RunSyncEngine;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Console\OutputStyle;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\RefreshDatabaseWithTenant;

uses(RefreshDatabaseWithTenant::class);

function seedUnsyncedMembers(int $total): void
{
    expect(Schema::hasTable('members'))->toBeTrue();
    if (! Schema::hasColumn('members', 'is_synced')) {
        Schema::table('members', function ($table) {
            $table->boolean('is_synced')->default(false);
            $table->uuid('sync_id')->nullable();
        });
    }

    $now = now()->toDateTimeString();
    $chunk = 200;
    for ($offset = 0; $offset < $total; $offset += $chunk) {
        $rows = [];
        $end = min($chunk, $total - $offset);
        for ($i = 0; $i < $end; $i++) {
            $n = $offset + $i + 1;
            $rows[] = [
                'name' => "Push Member {$n}",
                'code' => sprintf('PUSH%07d', $n),
                'address' => null,
                'email' => null,
                'created_at' => $now,
                'updated_at' => $now,
                'sync_id' => (string) Str::uuid(),
                'is_synced' => false,
            ];
        }
        DB::table('members')->insert($rows);
    }
}

function invokePush(RunSyncEngine $engine, string $token = 'test-token'): bool
{
    $method = new ReflectionMethod(RunSyncEngine::class, 'pushLocalData');
    $method->setAccessible(true);

    return $method->invoke($engine, $token);
}

function configurePushEngine(int $batchSize = 50, int $maxBatches = 2): RunSyncEngine
{
    config([
        'sync.batch_size' => $batchSize,
        'sync.max_push_batches_per_run' => $maxBatches,
        'sync.http_timeout' => 10,
    ]);

    $engine = app(RunSyncEngine::class);
    $engine->setLaravel(app());
    $input = new ArrayInput([]);
    $output = new OutputStyle($input, new BufferedOutput());
    $engine->setInput($input);
    $engine->setOutput($output);

    $ref = new ReflectionClass($engine);

    $batch = $ref->getProperty('batchSize');
    $batch->setAccessible(true);
    $batch->setValue($engine, $batchSize);

    $url = $ref->getProperty('liveServerUrl');
    $url->setAccessible(true);
    $url->setValue($engine, 'https://example.test/api/sync');

    $timeout = $ref->getProperty('httpTimeout');
    $timeout->setAccessible(true);
    $timeout->setValue($engine, 10);

    // Limit work to members so other tables with leftover seed data don't consume the batch budget.
    $tables = $ref->getProperty('tables');
    $tables->setAccessible(true);
    $tables->setValue($engine, ['members']);

    return $engine;
}

beforeEach(function () {
    Cache::flush();
});

it('caps push batches per run and resumes from sync_push_state', function () {
    seedUnsyncedMembers(250);

    Http::fake([
        'https://example.test/api/sync/push' => Http::response(['status' => 'success'], 200),
    ]);

    $engine = configurePushEngine(50, 2);

    invokePush($engine);

    expect(DB::table('members')->where('is_synced', true)->count())->toBe(100)
        ->and(Cache::get('sync_push_state'))->toMatchArray([
            'table' => 'members',
        ]);

    $state = Cache::get('sync_push_state');
    expect($state['after_id'])->toBeGreaterThan(0);

    invokePush($engine);

    expect(DB::table('members')->where('is_synced', true)->count())->toBe(200)
        ->and(Cache::get('sync_push_state.table') ?? data_get(Cache::get('sync_push_state'), 'table'))->toBe('members');

    // Finish remaining rows (50 left with max 2 batches of 50 → one more capped run + final).
    invokePush($engine);
    invokePush($engine);

    expect(DB::table('members')->where('is_synced', false)->count())->toBe(0)
        ->and(Cache::get('sync_push_state'))->toBeNull();
});

it('skips a failed push table and continues instead of aborting the whole push', function () {
    seedUnsyncedMembers(30);

    if (! Schema::hasTable('categories')) {
        $this->markTestSkipped('categories table missing');
    }
    if (! Schema::hasColumn('categories', 'is_synced')) {
        Schema::table('categories', function ($table) {
            $table->boolean('is_synced')->default(false);
            $table->uuid('sync_id')->nullable();
        });
    }

    DB::table('categories')->insert([
        'name' => 'Push Cat',
        'created_at' => now(),
        'updated_at' => now(),
        'sync_id' => (string) Str::uuid(),
        'is_synced' => false,
    ]);

    $calls = 0;
    Http::fake(function ($request) use (&$calls) {
        $calls++;
        $payload = $request->data();
        $tables = array_keys($payload['sync_data'] ?? []);
        $table = $tables[0] ?? '';

        if ($table === 'categories') {
            return Http::response(['status' => 'error', 'message' => 'boom'], 500);
        }

        return Http::response(['status' => 'success'], 200);
    });

    config([
        'sync.batch_size' => 50,
        'sync.max_push_batches_per_run' => 0,
    ]);

    $engine = configurePushEngine(50, 0);
    $ref = new ReflectionClass($engine);
    $tables = $ref->getProperty('tables');
    $tables->setAccessible(true);
    $tables->setValue($engine, ['categories', 'members']);

    invokePush($engine);

    expect(DB::table('categories')->where('name', 'Push Cat')->where('is_synced', false)->count())->toBe(1)
        ->and(DB::table('members')->where('is_synced', true)->count())->toBe(30)
        ->and($calls)->toBeGreaterThanOrEqual(2);
});
