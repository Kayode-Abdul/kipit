<?php

namespace App\Livewire\Desktop;

use App\Helpers\DesktopHelper;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Livewire\Component;

class SyncIndicator extends Component
{
    public bool $isSyncing = false;

    public ?string $lastSynced = null;

    public string $statusLabel = 'Synced';

    public string $statusDetail = '';

    public bool $isRepairing = false;

    public bool $hasBacklog = false;

    public function checkSyncStatus(): void
    {
        $this->isSyncing = (bool) Cache::get('sync_engine_running', false);

        $lastRun = Cache::get('sync_last_run');
        $this->lastSynced = $lastRun
            ? Carbon::parse($lastRun)->diffForHumans()
            : null;

        /** @var array<string, mixed> $metrics */
        $metrics = Cache::get('sync_last_metrics', []);
        $pushPending = (bool) ($metrics['push_pending'] ?? Cache::get('sync_push_state'));
        $pullPending = (bool) ($metrics['pull_pending'] ?? Cache::get('sync_pull_cursor'));
        $mediaPending = (int) ($metrics['media_pending'] ?? count(Cache::get('sync_media_queue', [])));
        $provisionPending = (bool) ($metrics['provision_pending'] ?? DesktopHelper::getProvisionCheckpoint());
        $preferCloud = (bool) ($metrics['prefer_cloud'] ?? false);

        $this->isRepairing = $preferCloud || $provisionPending;
        $this->hasBacklog = $pushPending || $pullPending || $mediaPending > 0 || $provisionPending;

        if ($this->isSyncing) {
            $this->statusLabel = 'Syncing...';
            $parts = [];
            if ($preferCloud) {
                $parts[] = 'cloud repair';
            }
            if ($pushPending) {
                $parts[] = 'push backlog';
            }
            if ($pullPending) {
                $parts[] = 'pull resume';
            }
            if ($mediaPending > 0) {
                $parts[] = $mediaPending.' media left';
            }
            $this->statusDetail = $parts !== [] ? implode(' · ', $parts) : 'Working';
        } elseif ($this->isRepairing) {
            $this->statusLabel = 'Repair pending';
            $this->statusDetail = $provisionPending
                ? 'First-install / provision resume ready'
                : 'Cloud-wins repair will continue on next sync';
        } elseif ($this->hasBacklog) {
            $this->statusLabel = 'Catching up';
            $parts = [];
            if ($pushPending) {
                $parts[] = 'push';
            }
            if ($pullPending) {
                $parts[] = 'pull';
            }
            if ($mediaPending > 0) {
                $parts[] = $mediaPending.' media';
            }
            $this->statusDetail = 'Pending: '.implode(', ', $parts);
        } else {
            $this->statusLabel = 'Synced';
            $this->statusDetail = $this->lastSynced
                ? 'Last sync '.$this->lastSynced
                : 'No sync yet';
        }
    }

    public function mount(): void
    {
        $this->checkSyncStatus();
    }

    public function render()
    {
        return view('livewire.desktop.sync-indicator');
    }
}
