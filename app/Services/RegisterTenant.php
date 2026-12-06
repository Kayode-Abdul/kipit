<?php

namespace App\Services;

use App\Constants\Role;
use App\Models\Tenants\About;
use App\Models\Tenants\User;
use App\Notifications\DomainCreated;
use App\Tenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Stancl\Tenancy\Exceptions\TenantDatabaseAlreadyExistsException;
use Throwable;

class RegisterTenant
{
    /**
     * How many free-trial (unactivated) shops one email may own.
     */
    public static function freeTrialShopLimit(): int
    {
        return max(1, (int) \App\Models\SystemSetting::get('free_trial_max_shops', 2));
    }

    /**
     * Count existing unactivated shops registered under this email.
     */
    public static function freeTrialShopCountForEmail(string $email): int
    {
        $email = strtolower(trim($email));

        return Tenant::query()
            ->get()
            ->filter(function (Tenant $tenant) use ($email) {
                return strcasecmp((string) $tenant->tenancy_email, $email) === 0
                    && ! $tenant->isActiveKey();
            })
            ->count();
    }

    public function create(array $data): Tenant
    {
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $data['email'] = $email;
        $hasActivationKey = filled($data['activation_key'] ?? null);

        // Free-trial registrations are capped per email; activation-key signups bypass the cap.
        if (! $hasActivationKey && $email !== '') {
            $limit = self::freeTrialShopLimit();
            if (self::freeTrialShopCountForEmail($email) >= $limit) {
                throw new \RuntimeException(
                    __('Free trial is limited to :count shops per email. Activate an existing shop or use an activation key to add more.', [
                        'count' => $limit,
                    ])
                );
            }
        }

        $name = strtolower(trim((string) ($data['name'] ?? '')));
        if ($name === '') {
            throw new \RuntimeException(__('Shop domain is required.'));
        }
        $data['name'] = $name;

        $dbDir = database_path();
        if (! is_dir($dbDir) || ! is_writable($dbDir)) {
            throw new \RuntimeException(
                __('Server cannot write shop databases. Ask support to make the database/ folder writable.')
            );
        }

        // Leftover SQLite from a previous failed signup blocks TenantCreated→CreateDatabase.
        $this->clearStaleShopDatabase($name);

        $tenant = null;

        try {
            try {
                $tenant = Tenant::create([
                    'id' => $name,
                    'tenancy_db_name' => 'kipit_'.$name,
                    'tenancy_db_connection' => 'sqlite',
                    'tenancy_email' => $email,
                    'full_name' => $data['full_name'] ?? ($data['shop_name'] ?? null),
                    'business_type' => $data['business_type'] ?? null,
                    'other_business_type' => $data['other_business_type'] ?? null,
                ]);
            } catch (TenantDatabaseAlreadyExistsException $e) {
                $this->clearStaleShopDatabase($name);
                $tenant = Tenant::create([
                    'id' => $name,
                    'tenancy_db_name' => 'kipit_'.$name,
                    'tenancy_db_connection' => 'sqlite',
                    'tenancy_email' => $email,
                    'full_name' => $data['full_name'] ?? ($data['shop_name'] ?? null),
                    'business_type' => $data['business_type'] ?? null,
                    'other_business_type' => $data['other_business_type'] ?? null,
                ]);
            }

            $tenant->domains()->create([
                'domain' => $data['domain'],
            ]);

            $owner = null;
            $shopName = $data['shop_name'] ?? ($data['full_name'] ?? 'Your shop');

            $tenant->run(function () use ($data, $shopName, &$owner) {
                // TenantCreated pipeline should migrate, but shared-host path/cache
                // issues have left empty SQLite files before — ensure schema exists.
                if (! Schema::hasTable('users')) {
                    Artisan::call('migrate', [
                        '--force' => true,
                        '--path' => 'database/migrations/tenant',
                        '--realpath' => false,
                    ]);
                }

                if (! Schema::hasTable('users')) {
                    throw new \RuntimeException(
                        __('Shop database could not be prepared. Please try again or contact support.')
                    );
                }

                $owner = User::create([
                    'name' => $data['full_name'] ?? null,
                    'email' => $data['email'],
                    'password' => bcrypt($data['password']),
                    'is_owner' => true,
                    'email_verified_at' => now(),
                ]);

                About::create([
                    'shop_name' => $shopName,
                    'shop_location' => $data['shop_location'] ?? null,
                    'business_type' => $data['business_type'] ?? null,
                    'other_business_type' => $data['other_business_type'] ?? null,
                ]);

                Artisan::call('db:seed', [
                    '--class' => 'PermissionSeeder',
                    '--force' => true,
                ]);
                Artisan::call('db:seed', [
                    '--class' => 'PaymentMethodSeeder',
                    '--force' => true,
                ]);
                Artisan::call('db:seed', [
                    '--class' => 'CategorySeeder',
                    '--force' => true,
                ]);
                $owner->assignRole(Role::admin);
            });

            $this->sendRegistrationEmail(
                tenant: $tenant,
                ownerEmail: $email,
                shopName: (string) $shopName,
                domain: (string) ($data['domain'] ?? ''),
                password: (string) ($data['password'] ?? ''),
            );

            return $tenant;
        } catch (Throwable $e) {
            Log::error('Shop registration failed; rolling back tenant', [
                'tenant_id' => $tenant?->id ?? $name,
                'email' => $email,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            if ($tenant) {
                $this->rollbackFailedTenant($tenant);
            } else {
                $this->clearStaleShopDatabase($name);
                Tenant::query()->whereKey($name)->delete();
            }

            if ($e instanceof \RuntimeException) {
                throw $e;
            }

            throw new \RuntimeException(
                __('Shop setup failed: :message', [
                    'message' => mb_substr($e->getMessage(), 0, 240),
                ]),
                previous: $e
            );
        }
    }

    protected function sendRegistrationEmail(
        Tenant $tenant,
        string $ownerEmail,
        string $shopName,
        string $domain,
        string $password,
    ): void {
        $shopUrl = 'https://'.ltrim($domain, '/').'/member';
        $passwordLength = max(8, strlen($password));
        $notification = new DomainCreated(
            shopUrl: $shopUrl,
            shopName: $shopName,
            username: $ownerEmail,
            passwordMask: str_repeat('*', $passwordLength),
        );

        try {
            Notification::route('mail', $ownerEmail)->notify($notification);
        } catch (Throwable $e) {
            Log::error('Failed to send shop registration email', [
                'email' => $ownerEmail,
                'tenant_id' => $tenant->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    protected function clearStaleShopDatabase(string $name): void
    {
        foreach (['kipit_'.$name, 'kipit_'.$name.'.sqlite'] as $dbName) {
            $path = database_path($dbName);
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    protected function rollbackFailedTenant(Tenant $tenant): void
    {
        $dbName = null;
        try {
            $dbName = $tenant->database()->getName();
        } catch (Throwable $e) {
            $dbName = 'kipit_'.$tenant->getTenantKey();
        }

        try {
            $tenant->delete();
        } catch (Throwable $e) {
            Log::error('Failed to roll back incomplete tenant after registration error', [
                'tenant_id' => $tenant->id,
                'message' => $e->getMessage(),
            ]);
        }

        if (is_string($dbName) && $dbName !== '') {
            $path = database_path($dbName);
            if (is_file($path)) {
                @unlink($path);
            }
        }

        $this->clearStaleShopDatabase((string) $tenant->getTenantKey());
    }
}
