<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class SqliteConnectionTuner
{
    /**
     * Enable WAL + busy timeout so POS UI and sync:run can coexist on large DBs.
     */
    public function tune(?string $connection = null): void
    {
        try {
            $db = $connection ? DB::connection($connection) : DB::connection();
            if ($db->getDriverName() !== 'sqlite') {
                return;
            }

            $pdo = $db->getPdo();
            $pdo->exec('PRAGMA journal_mode=WAL');
            $pdo->exec('PRAGMA busy_timeout=5000');
            $pdo->exec('PRAGMA synchronous=NORMAL');
            $pdo->exec('PRAGMA temp_store=MEMORY');
        } catch (Throwable $e) {
            Log::debug('SQLite pragma tune skipped: '.$e->getMessage());
        }
    }
}
