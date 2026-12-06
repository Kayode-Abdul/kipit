<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

it('creates a local backup zip without needing proc_open', function () {
    $backupDir = storage_path('app/backups');
    File::ensureDirectoryExists($backupDir);

    $before = collect(File::files($backupDir))
        ->map(fn ($f) => $f->getFilename())
        ->all();

    $this->artisan('backup:shared-host', ['--skip-upload' => true, '--keep' => 7])
        ->assertSuccessful();

    $after = collect(File::files($backupDir))
        ->filter(fn ($f) => str_starts_with($f->getFilename(), 'kipit-backup-') && str_ends_with($f->getFilename(), '.zip'))
        ->sortByDesc(fn ($f) => $f->getMTime())
        ->values();

    expect($after)->not->toBeEmpty();

    $latest = $after->first();
    expect($latest->getSize())->toBeGreaterThan(1000);

    $zip = new ZipArchive;
    expect($zip->open($latest->getPathname()))->toBeTrue();

    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = $zip->getNameIndex($i);
    }
    $zip->close();

    $joined = implode("\n", $names);
    expect($joined)->toContain('central.sql');

    // cleanup only files created by this test run
    foreach ($after as $file) {
        if (! in_array($file->getFilename(), $before, true)) {
            File::delete($file->getPathname());
        }
    }
});

it('registers the google filesystem driver', function () {
    config([
        'filesystems.disks.google' => [
            'driver' => 'google',
            'clientId' => 'test-client',
            'clientSecret' => 'test-secret',
            'refreshToken' => 'test-refresh',
            'folder' => '',
        ],
    ]);

    // Resolving the disk should not throw "Driver [google] is not supported".
    expect(fn () => Storage::disk('google'))
        ->not->toThrow(\InvalidArgumentException::class);
});
