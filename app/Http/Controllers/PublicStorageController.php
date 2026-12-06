<?php

namespace App\Http\Controllers;

use App\Services\FileEncryptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class PublicStorageController extends Controller
{
    /** @var list<string> */
    public const BLOCKED_PREFIXES = [
        'receipts/',
        'backups/',
        'backup-temp/',
        'framework/',
        'logs/',
        'app/private/',
        '.env',
    ];

    /** @var list<string> */
    public const ALLOWED_EXTENSIONS = [
        'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'ico',
        'pdf', 'mp4', 'webm', 'mov',
        'csv', 'xlsx', 'xls', 'doc', 'docx',
    ];

    public function show(Request $request, string $path): Response
    {
        $path = $this->normalizePath($path);
        if ($path === null) {
            abort(404);
        }

        $fullPath = $this->resolveExistingFile($path);
        if ($fullPath === null) {
            abort(404);
        }

        $contents = FileEncryptionService::getDecryptedContents($fullPath);
        if ($contents === '') {
            abort(404);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->buffer($contents) ?: 'application/octet-stream';

        return response($contents, 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'public, max-age=604800',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function normalizePath(string $path): ?string
    {
        $path = str_replace('\\', '/', $path);
        $path = ltrim($path, '/');

        if ($path === '' || str_contains($path, "\0")) {
            return null;
        }

        if (str_contains($path, '..')) {
            return null;
        }

        $lower = strtolower($path);
        foreach (self::BLOCKED_PREFIXES as $blocked) {
            if (str_starts_with($lower, strtolower($blocked)) || $lower === rtrim(strtolower($blocked), '/')) {
                return null;
            }
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($extension === '' || ! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            return null;
        }

        return $path;
    }

    public function resolveExistingFile(string $path): ?string
    {
        $uploadDisk = config('filesystems.upload_disk', 'public');
        $candidates = [
            Storage::disk($uploadDisk)->path($path),
            public_path('storage/'.$path),
            storage_path('app/public/'.$path),
        ];

        $allowedRoots = [];
        foreach ([
            Storage::disk($uploadDisk)->path(''),
            public_path('storage'),
            storage_path('app/public'),
        ] as $root) {
            $realRoot = realpath($root);
            if (is_string($realRoot) && $realRoot !== '') {
                $allowedRoots[] = $realRoot;
            }
        }

        foreach ($candidates as $candidate) {
            if (! is_string($candidate) || $candidate === '' || ! is_file($candidate)) {
                continue;
            }

            $realFile = realpath($candidate);
            if (! is_string($realFile) || $realFile === '') {
                continue;
            }

            foreach ($allowedRoots as $root) {
                if (str_starts_with($realFile, $root.DIRECTORY_SEPARATOR) || $realFile === $root) {
                    return $realFile;
                }
            }
        }

        return null;
    }
}
