<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Throwable;
use ZipArchive;

class SharedHostBackup extends Command
{
    protected $signature = 'backup:shared-host
        {--keep=7 : How many local backup zips to keep}
        {--skip-upload : Do not upload to Google Drive}';

    protected $description = 'Shared-host backup: PHP MySQL dump + tenant SQLite files (no proc_open/mysqldump).';

    public function handle(): int
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        if (! class_exists(ZipArchive::class)) {
            $this->error('ZipArchive PHP extension is required.');

            return self::FAILURE;
        }

        $stamp = now()->format('Y-m-d-His');
        $workDir = storage_path('app/backup-temp/shared-'.$stamp);
        $localDir = storage_path('app/backups');
        $zipPath = $localDir.'/kipit-backup-'.$stamp.'.zip';

        File::ensureDirectoryExists($workDir);
        File::ensureDirectoryExists($localDir);

        $lines = [];
        $ok = true;

        try {
            $sqlPath = $workDir.'/central.sql';
            $this->dumpMysqlToFile($sqlPath);
            $lines[] = 'Central MySQL dump: '.basename($sqlPath).' ('.$this->humanSize(filesize($sqlPath)).')';

            $tenantDir = $workDir.'/tenants';
            File::ensureDirectoryExists($tenantDir);
            $copied = $this->copyTenantDatabases($tenantDir);
            $lines[] = 'Tenant SQLite files copied: '.$copied;

            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Unable to create zip at '.$zipPath);
            }

            $this->addDirectoryToZip($zip, $workDir, 'kipit-backup-'.$stamp);
            $zip->close();

            $lines[] = 'Local zip: '.$zipPath.' ('.$this->humanSize(filesize($zipPath)).')';

            if (! $this->option('skip-upload')) {
                $upload = $this->uploadToGoogleDrive($zipPath);
                $lines[] = $upload;
            } else {
                $lines[] = 'Upload skipped (--skip-upload).';
            }

            $this->pruneLocalBackups((int) $this->option('keep'));
            $lines[] = 'Pruned local backups; keeping newest '.$this->option('keep').'.';
        } catch (Throwable $e) {
            $ok = false;
            $lines[] = 'ERROR: '.$e->getMessage();
        } finally {
            File::deleteDirectory($workDir);
        }

        foreach ($lines as $line) {
            $ok ? $this->info($line) : $this->line($line);
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    protected function dumpMysqlToFile(string $path): void
    {
        $connection = config('database.default', 'mysql');
        $driver = config("database.connections.{$connection}.driver");

        if ($driver !== 'mysql') {
            // Still copy sqlite central DB if used.
            $database = config("database.connections.{$connection}.database");
            if ($driver === 'sqlite' && is_string($database) && is_file($database)) {
                File::copy($database, preg_replace('/\.sql$/', '.sqlite', $path));

                return;
            }

            throw new \RuntimeException("Unsupported central DB driver [{$driver}] for shared-host backup.");
        }

        $pdo = DB::connection($connection)->getPdo();
        $dbName = (string) config("database.connections.{$connection}.database");

        $fh = fopen($path, 'wb');
        if ($fh === false) {
            throw new \RuntimeException('Cannot write SQL dump file.');
        }

        fwrite($fh, "-- Kipit shared-host backup\n");
        fwrite($fh, '-- Generated: '.now()->toDateTimeString()."\n");
        fwrite($fh, "SET FOREIGN_KEY_CHECKS=0;\n\n");
        fwrite($fh, 'CREATE DATABASE IF NOT EXISTS `'.str_replace('`', '``', $dbName)."`;\n");
        fwrite($fh, 'USE `'.str_replace('`', '``', $dbName)."`;\n\n");

        $tables = DB::connection($connection)->select('SHOW TABLES');
        $key = 'Tables_in_'.$dbName;

        foreach ($tables as $tableRow) {
            $table = (string) ($tableRow->{$key} ?? array_values((array) $tableRow)[0] ?? '');
            if ($table === '') {
                continue;
            }

            $create = DB::connection($connection)->selectOne('SHOW CREATE TABLE `'.str_replace('`', '``', $table).'`');
            $createSql = $create->{'Create Table'} ?? null;
            if (! is_string($createSql)) {
                continue;
            }

            fwrite($fh, 'DROP TABLE IF EXISTS `'.str_replace('`', '``', $table)."`;\n");
            fwrite($fh, $createSql.";\n\n");

            $rows = DB::connection($connection)->table($table)->orderByRaw('1')->cursor();
            $buffer = [];
            $count = 0;

            foreach ($rows as $row) {
                $values = [];
                foreach ((array) $row as $value) {
                    if (is_null($value)) {
                        $values[] = 'NULL';
                    } elseif (is_numeric($value) && ! is_string($value)) {
                        $values[] = (string) $value;
                    } else {
                        $values[] = $pdo->quote((string) $value);
                    }
                }
                $buffer[] = '('.implode(',', $values).')';
                $count++;

                if (count($buffer) >= 100) {
                    fwrite($fh, 'INSERT INTO `'.str_replace('`', '``', $table).'` VALUES '.implode(",\n", $buffer).";\n");
                    $buffer = [];
                }
            }

            if ($buffer !== []) {
                fwrite($fh, 'INSERT INTO `'.str_replace('`', '``', $table).'` VALUES '.implode(",\n", $buffer).";\n");
            }

            fwrite($fh, "-- rows: {$count} for {$table}\n\n");
        }

        fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
        fclose($fh);
    }

    protected function copyTenantDatabases(string $targetDir): int
    {
        $copied = 0;
        $databasePath = database_path();

        foreach (File::files($databasePath) as $file) {
            $name = $file->getFilename();
            // Tenant DBs are typically kipit_{shop} with no extension, or *.sqlite
            $isTenant = str_starts_with($name, 'kipit_')
                || str_ends_with($name, '.sqlite')
                || str_ends_with($name, '.sqlite3');

            if (! $isTenant) {
                continue;
            }

            File::copy($file->getPathname(), $targetDir.'/'.$name);
            $copied++;
        }

        return $copied;
    }

    protected function addDirectoryToZip(ZipArchive $zip, string $directory, string $zipRoot): void
    {
        $directory = rtrim($directory, DIRECTORY_SEPARATOR);
        $files = File::allFiles($directory);

        foreach ($files as $file) {
            $relative = $zipRoot.'/'.ltrim(str_replace($directory, '', $file->getPathname()), DIRECTORY_SEPARATOR);
            $zip->addFile($file->getPathname(), str_replace('\\', '/', $relative));
        }
    }

    protected function uploadToGoogleDrive(string $zipPath): string
    {
        $clientId = (string) config('filesystems.disks.google.clientId');
        $refresh = (string) config('filesystems.disks.google.refreshToken');

        if ($clientId === '' || $refresh === '') {
            return 'Google Drive not configured — kept local zip only.';
        }

        try {
            $remote = basename($zipPath);
            $stream = fopen($zipPath, 'r');
            if ($stream === false) {
                throw new \RuntimeException('Unable to open local zip for upload.');
            }

            try {
                Storage::disk('google')->writeStream($remote, $stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            return 'Uploaded to Google Drive as '.$remote;
        } catch (Throwable $e) {
            return 'Google Drive upload failed (local zip kept): '.$e->getMessage();
        }
    }

    protected function pruneLocalBackups(int $keep): void
    {
        $keep = max(1, $keep);
        $files = collect(File::files(storage_path('app/backups')))
            ->filter(fn ($f) => str_starts_with($f->getFilename(), 'kipit-backup-') && str_ends_with($f->getFilename(), '.zip'))
            ->sortByDesc(fn ($f) => $f->getMTime())
            ->values();

        foreach ($files->slice($keep) as $old) {
            File::delete($old->getPathname());
        }
    }

    protected function humanSize(int|false $bytes): string
    {
        $bytes = (int) $bytes;
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, 1).' '.$units[$i];
    }
}
