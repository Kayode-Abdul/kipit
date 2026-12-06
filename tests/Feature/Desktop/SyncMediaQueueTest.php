<?php

use App\Console\Commands\RunSyncEngine;
use Illuminate\Console\OutputStyle;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

beforeEach(function () {
    Cache::flush();
    Storage::fake('public');
    config([
        'filesystems.upload_disk' => 'public',
        'sync.sync_media_inline' => false,
        'sync.max_media_per_run' => 2,
    ]);
});

function syncEngineForMedia(): RunSyncEngine
{
    $engine = app(RunSyncEngine::class);
    $engine->setLaravel(app());
    $input = new ArrayInput([]);
    $engine->setInput($input);
    $engine->setOutput(new OutputStyle($input, new BufferedOutput()));

    $ref = new ReflectionClass($engine);
    $url = $ref->getProperty('liveServerUrl');
    $url->setAccessible(true);
    $url->setValue($engine, 'https://example.test/api/sync');

    $timeout = $ref->getProperty('httpTimeout');
    $timeout->setAccessible(true);
    $timeout->setValue($engine, 5);

    return $engine;
}

it('queues product images instead of uploading inline and drains a capped batch', function () {
    Storage::disk('public')->put('products/a.jpg', 'img-a');
    Storage::disk('public')->put('products/b.jpg', 'img-b');
    Storage::disk('public')->put('products/c.jpg', 'img-c');

    Http::fake([
        'https://example.test/api/sync/push/media' => Http::response(['status' => 'success'], 200),
    ]);

    $engine = syncEngineForMedia();
    $enqueue = new ReflectionMethod(RunSyncEngine::class, 'enqueueProductImages');
    $enqueue->setAccessible(true);
    $enqueue->invoke($engine, [
        'hero_images' => ['products/a.jpg', 'products/b.jpg', 'products/c.jpg'],
    ], 'push');

    expect(Cache::get('sync_media_queue'))->toHaveCount(3);

    $process = new ReflectionMethod(RunSyncEngine::class, 'processMediaQueue');
    $process->setAccessible(true);
    $processed = $process->invoke($engine, 'token');

    expect($processed)->toBe(2)
        ->and(Cache::get('sync_media_queue'))->toHaveCount(1);

    $processedAgain = $process->invoke($engine, 'token');
    expect($processedAgain)->toBe(1)
        ->and(Cache::get('sync_media_queue'))->toBeNull();
});
