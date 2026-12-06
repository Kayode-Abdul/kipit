<?php

namespace App\Console\Commands;

use App\Helpers\DesktopHelper;
use App\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class SyncDoctorCommand extends Command
{
    protected $signature = 'sync:doctor
        {--tenant= : Tenant id to inspect (recommended on SaaS)}
        {--all-tenants : Sample every tenant database for sync indexes}
        {--limit=50 : Max tenants to check with --all-tenants}';

    protected $description = 'Print desktop/SaaS sync readiness checklist (indexes, queues, config).';

    /**
     * @var list<string>
     */
    protected array $indexedTables = [
        'products', 'members', 'sellings', 'selling_details', 'stocks',
        'purchasings', 'categories', 'suppliers', 'users',
        'stock_opnames', 'stock_opname_items', 'receivables', 'receivable_items',
        'receivable_payments', 'cash_drawers', 'cart_items', 'payment_methods', 'vouchers',
    ];

    public function handle(): int
    {
        $this->info('Kipit sync doctor');
        $this->line('desktop='.(DesktopHelper::isDesktopApp() ? 'yes' : 'no'));
        $this->line('batch_size='.config('sync.batch_size'));
        $this->line('max_pull_batches_per_run='.config('sync.max_pull_batches_per_run'));
        $this->line('max_push_batches_per_run='.config('sync.max_push_batches_per_run'));
        $this->line('sync_media_inline='.(config('sync.sync_media_inline') ? 'yes' : 'no'));
        $this->line('max_media_per_run='.config('sync.max_media_per_run'));
        $this->line('integrity_verify_minutes='.config('sync.integrity_verify_minutes'));
        $this->line('integrity_deep_verify_hours='.config('sync.integrity_deep_verify_hours'));
        $this->line('sentry_dsn='.(filled(config('sentry.dsn')) ? 'configured' : 'missing'));
        $this->line('error_webhook='.(filled(config('services.error_webhook_url')) ? 'configured' : 'missing'));

        $this->newLine();
        $this->info('Runtime state');
        $this->line('push_pending='.json_encode(Cache::get('sync_push_state')));
        $this->line('pull_cursor='.(string) Cache::get('sync_pull_cursor'));
        $this->line('media_queue='.count(Cache::get('sync_media_queue', [])));
        $this->line('provision_checkpoint='.json_encode(DesktopHelper::getProvisionCheckpoint()));
        $this->line('last_metrics='.json_encode(Cache::get('sync_last_metrics')));

        if ($this->option('all-tenants')) {
            return $this->checkAllTenants((int) $this->option('limit'));
        }

        $tenantId = $this->option('tenant');
        if (is_string($tenantId) && $tenantId !== '') {
            return $this->checkTenantById($tenantId);
        }

        if (DesktopHelper::isDesktopApp() || tenant()) {
            return $this->reportIndexHealth('current connection');
        }

        $this->newLine();
        $this->warn('No tenant context. Re-run with --tenant=SHOP_ID or --all-tenants');
        $this->line('Example: php artisan sync:doctor --tenant=steadfast');

        return self::SUCCESS;
    }

    protected function checkTenantById(string $tenantId): int
    {
        $tenant = Tenant::query()->find($tenantId);
        if (! $tenant) {
            $this->error("Tenant [{$tenantId}] not found.");

            return self::FAILURE;
        }

        tenancy()->initialize($tenant);
        try {
            return $this->reportIndexHealth('tenant:'.$tenantId);
        } finally {
            tenancy()->end();
        }
    }

    protected function checkAllTenants(int $limit): int
    {
        $limit = max(1, $limit);
        $failed = 0;
        $checked = 0;

        Tenant::query()->orderBy('id')->limit($limit)->each(function (Tenant $tenant) use (&$failed, &$checked) {
            $checked++;
            $this->newLine();
            $this->info('--- tenant '.$tenant->getTenantKey().' ---');
            try {
                tenancy()->initialize($tenant);
                $code = $this->reportIndexHealth('tenant:'.$tenant->getTenantKey(), quietOk: true);
                if ($code !== self::SUCCESS) {
                    $failed++;
                }
            } catch (\Throwable $e) {
                $failed++;
                $this->error('Failed: '.$e->getMessage());
            } finally {
                try {
                    tenancy()->end();
                } catch (\Throwable $e) {
                    // ignore
                }
            }
        });

        $this->newLine();
        $this->line("Checked {$checked} tenant(s); {$failed} with missing indexes.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    protected function reportIndexHealth(string $label, bool $quietOk = false): int
    {
        $this->newLine();
        $this->info("Composite sync indexes ({$label})");
        $missing = 0;

        foreach ($this->indexedTables as $table) {
            if (! Schema::hasTable($table)) {
                $this->line("{$table}: (missing table)");

                continue;
            }

            $updated = Schema::hasColumn($table, 'updated_at')
                ? Schema::hasIndex($table, $table.'_updated_at_id_index')
                : true;
            $synced = ! Schema::hasColumn($table, 'is_synced')
                || Schema::hasIndex($table, $table.'_is_synced_id_index');

            if ($updated && $synced) {
                if (! $quietOk) {
                    $this->line("{$table}: ok");
                }
            } else {
                $missing++;
                $this->warn("{$table}: missing index(es) — run tenants:migrate / __migrate");
            }
        }

        if ($missing > 0) {
            $this->error("Doctor found {$missing} table(s) needing sync index migration on {$label}.");

            return self::FAILURE;
        }

        $this->info("Doctor OK — sync indexes present on {$label}.");

        return self::SUCCESS;
    }
}
