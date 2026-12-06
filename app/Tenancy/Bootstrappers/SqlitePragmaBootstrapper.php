<?php

namespace App\Tenancy\Bootstrappers;

use App\Services\SqliteConnectionTuner;
use Stancl\Tenancy\Contracts\TenancyBootstrapper;
use Stancl\Tenancy\Contracts\Tenant;

class SqlitePragmaBootstrapper implements TenancyBootstrapper
{
    public function __construct(protected SqliteConnectionTuner $tuner)
    {
    }

    public function bootstrap(Tenant $tenant): void
    {
        $this->tuner->tune();
    }

    public function revert(): void
    {
        // no-op
    }
}
