<?php

namespace App\Services;

use App\Helpers\DesktopHelper;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class DatabaseIntegrityService
{
    public const CACHE_INTEGRITY_FAILED = 'desktop_integrity_failed';

    public const CACHE_CLOUD_WINS_REPAIR = 'desktop_cloud_wins_repair';

    public const CACHE_LAST_DEEP_VERIFY = 'integrity_last_deep_verified_at';

    public const MODE_CHEAP = 'cheap';

    public const MODE_DEEP = 'deep';

    /**
     * Auth + commercial data covered by integrity fingerprints.
     *
     * @var list<string>
     */
    protected array $protectedTables = [
        'users',
        'roles',
        'permissions',
        'role_has_permissions',
        'model_has_roles',
        'model_has_permissions',
        'products',
        'stocks',
        'categories',
        'members',
        'sellings',
        'selling_details',
        'purchasings',
        'stock_opnames',
        'stock_opname_items',
        'receivables',
        'receivable_items',
        'receivable_payments',
        'cash_drawers',
        'payment_methods',
        'suppliers',
        'vouchers',
        'settings',
        'abouts',
    ];

    /**
     * @return array{valid: bool, message: string, checksum?: string, mode?: string}
     */
    public function verify(string $mode = self::MODE_CHEAP): array
    {
        if (! DesktopHelper::isDesktopApp()) {
            return ['valid' => true, 'message' => 'Not desktop — skipped.', 'mode' => $mode];
        }

        $mode = $mode === self::MODE_DEEP ? self::MODE_DEEP : self::MODE_CHEAP;
        $checksumPath = $this->getChecksumPath($mode);

        if (! file_exists($checksumPath)) {
            $checksum = $this->generateChecksum($mode);

            return [
                'valid' => true,
                'message' => "First run — {$mode} checksum generated and stored.",
                'checksum' => $checksum,
                'mode' => $mode,
            ];
        }

        $storedChecksum = trim((string) file_get_contents($checksumPath));
        $currentChecksum = $this->computeChecksum($mode);

        if (hash_equals($storedChecksum, $currentChecksum)) {
            if ($mode === self::MODE_DEEP) {
                Cache::forget(self::CACHE_INTEGRITY_FAILED);
            }

            return [
                'valid' => true,
                'message' => "Database integrity verified ({$mode}).",
                'checksum' => $currentChecksum,
                'mode' => $mode,
            ];
        }

        Cache::put(self::CACHE_INTEGRITY_FAILED, true, 86400);

        Log::warning("Database integrity check FAILED ({$mode}).", [
            'stored' => $storedChecksum,
            'computed' => $currentChecksum,
        ]);

        return [
            'valid' => false,
            'message' => "Database integrity check failed ({$mode}). Local data may have been altered outside Kipit POS. Cloud repair is required.",
            'checksum' => $currentChecksum,
            'mode' => $mode,
        ];
    }

    /**
     * Routine sync path: cheap first; deep on interval or when cheap fails.
     *
     * @return array{valid: bool, message: string, mode: string}
     */
    public function verifyForSync(): array
    {
        $cheap = $this->verify(self::MODE_CHEAP);
        if (! $cheap['valid']) {
            $deep = $this->verify(self::MODE_DEEP);
            Cache::put(self::CACHE_LAST_DEEP_VERIFY, now(), 86400 * 7);

            return [
                'valid' => $deep['valid'],
                'message' => $deep['valid']
                    ? 'Cheap check drifted but deep fingerprint matched.'
                    : $deep['message'],
                'mode' => self::MODE_DEEP,
            ];
        }

        $deepHours = max(1, (int) config('sync.integrity_deep_verify_hours', 24));
        $lastDeep = Cache::get(self::CACHE_LAST_DEEP_VERIFY);
        $deepDue = ! $lastDeep || now()->diffInHours($lastDeep) >= $deepHours;

        if ($deepDue) {
            $deep = $this->verify(self::MODE_DEEP);
            Cache::put(self::CACHE_LAST_DEEP_VERIFY, now(), 86400 * 7);

            return [
                'valid' => $deep['valid'],
                'message' => $deep['message'],
                'mode' => self::MODE_DEEP,
            ];
        }

        return [
            'valid' => true,
            'message' => $cheap['message'],
            'mode' => self::MODE_CHEAP,
        ];
    }

    public function generateChecksum(string $mode = self::MODE_CHEAP): string
    {
        $mode = $mode === self::MODE_DEEP ? self::MODE_DEEP : self::MODE_CHEAP;
        $checksum = $this->computeChecksum($mode);
        $this->storeChecksum($checksum, $mode);
        if ($mode === self::MODE_DEEP) {
            Cache::forget(self::CACHE_INTEGRITY_FAILED);
        }

        return $checksum;
    }

    public function refreshChecksum(): string
    {
        $this->generateChecksum(self::MODE_CHEAP);

        return $this->generateChecksum(self::MODE_DEEP);
    }

    public function computeChecksum(string $mode = self::MODE_CHEAP): string
    {
        $mode = $mode === self::MODE_DEEP ? self::MODE_DEEP : self::MODE_CHEAP;

        return hash_hmac('sha256', $this->buildDataFingerprint($mode), $this->getHmacKey($mode));
    }

    public function markCloudWinsRepair(): void
    {
        Cache::put(self::CACHE_CLOUD_WINS_REPAIR, true, 86400);
        Cache::put(self::CACHE_INTEGRITY_FAILED, true, 86400);
    }

    public function clearCloudWinsRepair(): void
    {
        Cache::forget(self::CACHE_CLOUD_WINS_REPAIR);
        Cache::forget(self::CACHE_INTEGRITY_FAILED);
    }

    public function shouldPreferCloud(): bool
    {
        return (bool) Cache::get(self::CACHE_CLOUD_WINS_REPAIR, false)
            || (bool) Cache::get(self::CACHE_INTEGRITY_FAILED, false);
    }

    /**
     * @return list<string>
     */
    public function protectedTables(): array
    {
        return $this->protectedTables;
    }

    protected function buildDataFingerprint(string $mode): string
    {
        $parts = [];

        foreach ($this->protectedTables as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $parts[] = $mode === self::MODE_DEEP
                ? $this->tableFingerprintDeep($table)
                : $this->tableFingerprintCheap($table);
        }

        return implode('|', $parts);
    }

    protected function tableFingerprintCheap(string $table): string
    {
        try {
            $count = (int) DB::table($table)->count();
            $maxId = Schema::hasColumn($table, 'id')
                ? (string) (DB::table($table)->max('id') ?? '0')
                : '0';
            $maxUpdated = Schema::hasColumn($table, 'updated_at')
                ? (string) (DB::table($table)->max('updated_at') ?? '')
                : '';

            return $table.':'.$count.':'.$maxId.':'.$maxUpdated;
        } catch (\Throwable $e) {
            Log::warning("Cheap integrity fingerprint failed for {$table}: ".$e->getMessage());

            return $table.':error';
        }
    }

    protected function tableFingerprintDeep(string $table): string
    {
        try {
            $count = (int) DB::table($table)->count();
            $maxUpdated = '';
            if (Schema::hasColumn($table, 'updated_at')) {
                $maxUpdated = (string) (DB::table($table)->max('updated_at') ?? '');
            }

            $hash = hash_init('sha256');
            $columns = ['id'];
            if (Schema::hasColumn($table, 'sync_id')) {
                $columns[] = 'sync_id';
            }
            if (Schema::hasColumn($table, 'updated_at')) {
                $columns[] = 'updated_at';
            }

            if (Schema::hasColumn($table, 'id')) {
                DB::table($table)
                    ->orderBy('id')
                    ->select($columns)
                    ->chunkById(2_000, function ($rows) use ($hash) {
                        foreach ($rows as $row) {
                            $data = (array) $row;
                            ksort($data);
                            hash_update($hash, json_encode($data, JSON_UNESCAPED_UNICODE).';');
                        }
                    });
            } else {
                hash_update($hash, 'count:'.$count);
            }

            return $table.':'.$count.':'.$maxUpdated.':'.hash_final($hash);
        } catch (\Throwable $e) {
            Log::warning("Deep integrity fingerprint failed for {$table}: ".$e->getMessage());

            return $table.':error';
        }
    }

    protected function getHmacKey(string $mode): string
    {
        $appKey = config('app.key') ?: 'base64:kipitDesktopSecretKey2026DefaultSaltKey=';

        return hash('sha256', $appKey.'kipit-desktop-integrity-v3-'.$mode);
    }

    protected function getChecksumPath(string $mode): string
    {
        $suffix = $mode === self::MODE_DEEP ? 'deep' : 'cheap';

        return DesktopHelper::getConfigDir().DIRECTORY_SEPARATOR.'database.checksum.'.$suffix;
    }

    protected function storeChecksum(string $checksum, string $mode): void
    {
        $configDir = DesktopHelper::getConfigDir();
        if (! is_dir($configDir)) {
            mkdir($configDir, 0700, true);
        }

        $checksumPath = $this->getChecksumPath($mode);
        file_put_contents($checksumPath, $checksum);

        if (PHP_OS_FAMILY !== 'Windows') {
            chmod($checksumPath, 0600);
        }

        // Keep legacy path in sync with deep checksum for older tooling.
        if ($mode === self::MODE_DEEP) {
            $legacy = DesktopHelper::getConfigDir().DIRECTORY_SEPARATOR.'database.checksum';
            file_put_contents($legacy, $checksum);
            if (PHP_OS_FAMILY !== 'Windows') {
                @chmod($legacy, 0600);
            }
        }
    }
}
