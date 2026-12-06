<?php

function clearMaintenanceTokenSources(?string $token = null): void
{
    config(['app.maintenance_token' => $token ?? '']);

    if ($token === null || $token === '') {
        putenv('MAINTENANCE_TOKEN');
        unset($_ENV['MAINTENANCE_TOKEN'], $_SERVER['MAINTENANCE_TOKEN']);

        return;
    }

    putenv('MAINTENANCE_TOKEN='.$token);
    $_ENV['MAINTENANCE_TOKEN'] = $token;
    $_SERVER['MAINTENANCE_TOKEN'] = $token;
}

it('blocks maintenance routes when MAINTENANCE_TOKEN is empty', function () {
    clearMaintenanceTokenSources('');

    $this->get('/__schedule')->assertForbidden();
});

it('blocks maintenance routes with a wrong token', function () {
    clearMaintenanceTokenSources('correct-token');

    $this->get('/__schedule?token=wrong-token')->assertForbidden();
});

it('allows maintenance routes with a matching token', function () {
    clearMaintenanceTokenSources('correct-token');

    $this->get('/__schedule?token=correct-token')->assertOk();
});

it('allows maintenance routes with X-Maintenance-Token header', function () {
    clearMaintenanceTokenSources('header-token');

    $this->withHeaders([
        'X-Maintenance-Token' => 'header-token',
    ])->get('/__schedule')->assertOk();
});
