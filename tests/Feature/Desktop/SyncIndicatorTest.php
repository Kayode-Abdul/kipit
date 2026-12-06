<?php

use App\Livewire\Desktop\SyncIndicator;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

beforeEach(function () {
    Cache::flush();
});

it('shows backlog and repair state from sync metrics', function () {
    Cache::put('sync_last_run', now()->subMinutes(3), 86400);
    Cache::put('sync_last_metrics', [
        'push_pending' => true,
        'pull_pending' => false,
        'media_pending' => 12,
        'prefer_cloud' => false,
        'provision_pending' => false,
    ], 86400);

    Livewire::test(SyncIndicator::class)
        ->call('checkSyncStatus')
        ->assertSet('hasBacklog', true)
        ->assertSet('isRepairing', false)
        ->assertSet('statusLabel', 'Catching up');

    Cache::put('sync_last_metrics', [
        'prefer_cloud' => true,
        'push_pending' => false,
        'pull_pending' => true,
        'media_pending' => 0,
        'provision_pending' => false,
    ], 86400);
    Cache::put('sync_engine_running', true, 60);

    Livewire::test(SyncIndicator::class)
        ->call('checkSyncStatus')
        ->assertSet('isSyncing', true)
        ->assertSet('isRepairing', true)
        ->assertSet('statusLabel', 'Syncing...');
});
