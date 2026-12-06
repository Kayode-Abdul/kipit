<div wire:poll.5s="checkSyncStatus" class="flex items-center text-sm">
  @php
    $title = trim($statusDetail !== '' ? $statusDetail : ($lastSynced ? 'Last synced: '.$lastSynced : 'Sync status'));
  @endphp

  @if ($isSyncing)
    <div class="flex items-center text-primary-500 font-medium px-3 py-1 rounded-full bg-primary-50 dark:bg-primary-950/50" title="{{ $title }}">
      <svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-primary-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
      </svg>
      <span>{{ $statusLabel }}</span>
    </div>
  @elseif ($isRepairing)
    <div class="flex items-center text-amber-600 dark:text-amber-400 px-3 py-1 rounded-full bg-amber-50 dark:bg-amber-950/40" title="{{ $title }}">
      <svg class="mr-2 h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
      </svg>
      <span class="hidden sm:inline">{{ $statusLabel }}</span>
    </div>
  @elseif ($hasBacklog)
    <div class="flex items-center text-sky-600 dark:text-sky-400 px-3 py-1" title="{{ $title }}">
      <svg class="mr-2 h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182" />
      </svg>
      <span class="hidden sm:inline">{{ $statusLabel }}</span>
    </div>
  @else
    <div class="flex items-center text-gray-500 dark:text-gray-400 px-3 py-1" title="{{ $title }}">
      <svg class="mr-2 h-4 w-4 text-green-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
      </svg>
      <span class="hidden sm:inline">{{ $statusLabel }}</span>
    </div>
  @endif
</div>
