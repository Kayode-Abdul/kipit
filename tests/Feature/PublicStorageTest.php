<?php

use App\Http\Controllers\PublicStorageController;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    config(['filesystems.upload_disk' => 'public']);
});

it('normalizes and rejects unsafe storage paths', function (string $path) {
    $controller = app(PublicStorageController::class);

    expect($controller->normalizePath($path))->toBeNull();
})->with([
    '../.env',
    '..\\secrets.txt',
    'receipts/KR-1.pdf',
    'backups/kipit-backup.zip',
    'backup-temp/tmp.sql',
    'logs/laravel.log',
    'framework/cache/data',
    'products/photo.exe',
    'products/no-extension',
    "products/null\0.jpg",
]);

it('allows safe public asset paths', function (string $path) {
    $controller = app(PublicStorageController::class);

    expect($controller->normalizePath($path))->toBe($path);
})->with([
    'blog/cover.jpg',
    'products/sku-1.png',
    'profile/avatar.webp',
    'categories/food.gif',
]);

it('serves an allowed public image and blocks traversal', function () {
    $disk = Storage::disk('public');
    $disk->put('products/demo.jpg', 'fake-image-bytes');

    // Storage::fake paths still work with controller via disk path.
    $relative = 'products/demo.jpg';
    $absolute = $disk->path($relative);
    File::ensureDirectoryExists(dirname($absolute));
    if (! is_file($absolute)) {
        file_put_contents($absolute, 'fake-image-bytes');
    }

    $this->get('/storage/'.$relative)
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->get('/storage/../.env')->assertNotFound();
    $this->get('/storage/receipts/secret.pdf')->assertNotFound();
    $this->get('/storage/products/demo.exe')->assertNotFound();
});
