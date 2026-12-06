<?php

use App\Livewire\Forms\Auth\RegisterTenantForm;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

use Illuminate\Support\Facades\Artisan;

// Shared-hosting ops routes — require MAINTENANCE_TOKEN (?token= or X-Maintenance-Token)
Route::middleware('maintenance.token')->group(function () {
    Route::get('/__migrate', function () {
        @set_time_limit(300);
        @ini_set('max_execution_time', '300');

        $output = [];
        $failed = false;
        $tenantMigrationsPath = 'database/migrations/tenant';
        $tenantMigrationsDir = base_path($tenantMigrationsPath);
        $tenantMigrationFiles = is_dir($tenantMigrationsDir)
            ? collect(\Illuminate\Support\Facades\File::files($tenantMigrationsDir))
                ->map(fn ($f) => $f->getFilename())
                ->sort()
                ->values()
                ->all()
            : [];

        $output[] = "=== Tenant migrations disk check ===\n"
            ."path={$tenantMigrationsDir}\n"
            .'exists='.(is_dir($tenantMigrationsDir) ? 'yes' : 'no')."\n"
            .'file_count='.count($tenantMigrationFiles)."\n"
            .'config_cached='.(app()->configurationIsCached() ? 'yes' : 'no')."\n"
            .'latest='.(end($tenantMigrationFiles) ?: '(none)');

        try {
            // Central (landlord) migrations
            Artisan::call('migrate', ['--force' => true]);
            $output[] = "=== Central migrate ===\n".Artisan::output();
        } catch (\Throwable $e) {
            $failed = true;
            $output[] = "=== Central migrate ERROR ===\n".$e->getMessage();
        }

        $targetMigration = '2026_11_29_091500_add_more_composite_sync_indexes_for_scale';

        // Migrate each tenant separately so one missing DB cannot block the rest.
        foreach (\App\Tenant::query()->cursor() as $tenant) {
            $tenantKey = (string) $tenant->getTenantKey();
            $dbName = $tenant->database()->getName();

            try {
                $manager = $tenant->database()->manager();

                if (! $manager->databaseExists($dbName)) {
                    $output[] = "=== Tenant {$tenantKey}: creating missing database {$dbName} ===";
                    $tenant->database()->makeCredentials();
                    $manager->createDatabase($tenant);
                }

                // Initialize tenancy ourselves so diagnostics + migrate hit the real shop DB
                // (SQLite file under database/, not a MySQL schema of the same name).
                tenancy()->initialize($tenant);

                $conn = config('database.default');
                $driver = (string) config("database.connections.{$conn}.driver");
                $database = (string) config("database.connections.{$conn}.database");
                $recorded = \Illuminate\Support\Facades\DB::table('migrations')
                    ->where('migration', $targetMigration)
                    ->exists();
                $recordedCount = (int) \Illuminate\Support\Facades\DB::table('migrations')->count();
                $onDiskNames = collect($tenantMigrationFiles)
                    ->map(fn ($f) => str_ends_with($f, '.php') ? substr($f, 0, -4) : $f);
                $pending = $onDiskNames
                    ->diff(\Illuminate\Support\Facades\DB::table('migrations')->pluck('migration'))
                    ->values()
                    ->all();

                $diag = "=== Tenant {$tenantKey} diagnose ({$dbName}) ===\n"
                    ."connection={$conn}\n"
                    ."driver={$driver}\n"
                    ."database={$database}\n"
                    ."migrations_rows={$recordedCount}\n"
                    ."target_recorded=".($recorded ? 'yes' : 'no')."\n"
                    .'pending_count='.count($pending)."\n"
                    .'pending_latest='.(end($pending) ?: '(none)');

                // Prefer plain migrate while tenant is initialized — avoids Artisan
                // tenants:migrate edge cases on shared hosting.
                Artisan::call('migrate', [
                    '--force' => true,
                    '--path' => $tenantMigrationsPath,
                    '--realpath' => false,
                ]);
                $output[] = $diag."\n\n=== Tenant {$tenantKey} migrate ===\n".Artisan::output();
            } catch (\Throwable $e) {
                $failed = true;
                $output[] = "=== Tenant {$tenantKey} ERROR ({$dbName}) ===\n".$e->getMessage();
            } finally {
                try {
                    tenancy()->end();
                } catch (\Throwable $e) {
                    // ignore
                }
            }
        }

        $status = $failed ? 500 : 200;

        return response('<pre>'.e(implode("\n\n", $output)).'</pre>', $status);
    });

    Route::get('/__backup', function () {
        try {
            @set_time_limit(300);
            // Shared hosts often disable proc_open (blocks Spatie mysqldump). Use PHP dump instead.
            $exit = Artisan::call('backup:shared-host');
            $body = Artisan::output() ?: "backup:shared-host finished with exit {$exit}\n";

            return response('<pre>'.e($body).'</pre>', $exit === 0 ? 200 : 500);
        } catch (\Throwable $e) {
            return response('<pre>'.e($e->getMessage()).'</pre>', 500);
        }
    });

    Route::get('/__queue', function () {
        try {
            $default = (string) config('queue.default', 'sync');
            if ($default === 'sync') {
                return '<pre>QUEUE_CONNECTION=sync — no worker needed. Jobs run inline.</pre>';
            }

            // Shared hosts often disable pcntl; avoid daemon worker (--stop-when-empty).
            // Process jobs one-by-one with --once instead.
            @set_time_limit(120);
            $max = 50;
            $processed = 0;
            $lines = ["connection={$default}"];

            for ($i = 0; $i < $max; $i++) {
                $pending = \Illuminate\Support\Facades\DB::table('jobs')->count();
                if ($pending === 0) {
                    $lines[] = 'queue empty';
                    break;
                }

                Artisan::call('queue:work', [
                    '--once' => true,
                    '--sleep' => 0,
                    '--tries' => 3,
                ]);
                $processed++;
                $lines[] = trim(Artisan::output()) ?: "processed job #{$processed} (pending was {$pending})";

                if (\Illuminate\Support\Facades\DB::table('jobs')->count() >= $pending) {
                    $lines[] = 'stopped: job count did not decrease (check failed_jobs)';
                    break;
                }
            }

            $lines[] = "done; processed={$processed}";

            return '<pre>'.e(implode("\n", $lines)).'</pre>';
        } catch (\Throwable $e) {
            return response('<pre>'.e($e->getMessage()).'</pre>', 500);
        }
    });

    // For hosts without shell cron: hit this every minute via cron-job.org / EasyCron.
    Route::get('/__schedule', function () {
        try {
            @set_time_limit(120);
            Artisan::call('schedule:run');

            return '<pre>'.e(Artisan::output() ?: "schedule:run completed\n").'</pre>';
        } catch (\Throwable $e) {
            return response('<pre>'.e($e->getMessage()).'</pre>', 500);
        }
    });

    Route::get('/clear-cache', function () {
        try {
            Artisan::call('package:discover', ['--ansi' => false]);
            Artisan::call('optimize:clear');

            return '<pre>'.e(Artisan::output()).'</pre>';
        } catch (\Throwable $e) {
            return response('<pre>'.e($e->getMessage()).'</pre>', 500);
        }
    });

    Route::get('/__paystack-ping', function () {
        $secret = (string) config('services.paystack.secret_key', '');
        $lines = [
            'secret_configured='.($secret !== '' ? 'yes' : 'no'),
            'secret_prefix='.($secret !== '' ? substr($secret, 0, 7).'...' : '(empty)'),
        ];

        try {
            $started = microtime(true);
            $response = \Illuminate\Support\Facades\Http::withToken($secret)
                ->timeout(8)
                ->connectTimeout(4)
                ->get('https://api.paystack.co/bank?perPage=1');
            $ms = (int) round((microtime(true) - $started) * 1000);
            $lines[] = 'http_status='.$response->status();
            $lines[] = 'latency_ms='.$ms;
            $lines[] = 'body_snippet='.substr($response->body(), 0, 200);
        } catch (\Throwable $e) {
            $lines[] = 'error='.$e->getMessage();
        }

        return '<pre>'.e(implode("\n", $lines)).'</pre>';
    });
});
// Serve uploaded files when the web server does not map /storage directly
// (common on shared hosting). Also decrypts desktop-encrypted assets.
// Hardened: path traversal blocked, sensitive prefixes denied, extension allowlist, realpath jail.
Route::get('/storage/{path}', [\App\Http\Controllers\PublicStorageController::class, 'show'])
    ->where('path', '.*')
    ->name('public.storage');

if (\App\Helpers\DesktopHelper::isDesktopApp()) {
    Route::get('/', function () {
        return redirect()->route('desktop.splash');
    });
} else {
    Volt::route('/', 'pages/welcome');
}
Volt::route('/download', 'pages/download')->name('download');
Volt::route('/pricing', 'pages/pricing')->name('pricing');

Route::get('/receipts/{receipt}/download', function (\App\Models\AdminReceipt $receipt, \Illuminate\Http\Request $request) {
    if (! $request->hasValidSignature()) {
        abort(403, 'This download link has expired or is invalid.');
    }

    $token = (string) $request->query('token', '');
    if (! hash_equals($receipt->downloadToken(), $token)) {
        abort(403, 'Invalid download token.');
    }

    $contents = $receipt->pdfContents();
    if ($contents === null) {
        abort(404);
    }

    return response($contents, 200, [
        'Content-Type' => 'application/pdf',
        'Content-Disposition' => 'attachment; filename="receipt-'.$receipt->receipt_number.'.pdf"',
        'Cache-Control' => 'private, no-store',
    ]);
})->name('admin.receipts.download');

// Legal & Support static pages
Route::view('/privacy', 'pages.legal.privacy')->name('privacy');
Route::view('/terms', 'pages.legal.terms')->name('terms');
Route::view('/cookies', 'pages.legal.cookies')->name('cookies');
Route::view('/security', 'pages.legal.security')->name('security');
Route::view('/getting-started', 'pages.support.getting-started')->name('getting-started');
Route::view('/help', 'pages.support.help')->name('help');
Route::view('/api-docs', 'pages.support.api')->name('api-docs');
Volt::route('/contact', 'pages/support/contact')->name('contact');
Volt::route('/blog', 'pages/blog/index')->name('blog.index');
Volt::route('/blog/{slug}', 'pages/blog/show')->name('blog.show');
Route::view('/status', 'pages.support.status')->name('status');
Route::view('/offline', 'offline');

Route::get('/robots.txt', function () {
    $body = implode("\n", [
        'User-agent: *',
        'Allow: /',
        'Disallow: /admin',
        'Disallow: /member',
        'Disallow: /livewire',
        'Disallow: /__migrate',
        'Disallow: /__backup',
        'Disallow: /__queue',
        'Disallow: /__schedule',
        'Disallow: /clear-cache',
        'Disallow: /receipts/',
        '',
        'Sitemap: '.url('/sitemap.xml'),
        '',
    ]);

    return response($body, 200, [
        'Content-Type' => 'text/plain; charset=UTF-8',
        'Cache-Control' => 'public, max-age=3600',
    ]);
})->name('robots');

Route::get('/sitemap.xml', function () {
    $urls = [
        url('/'),
        route('download'),
        route('pricing'),
        route('blog.index'),
        route('getting-started'),
        route('help'),
        route('api-docs'),
        route('contact'),
        route('status'),
        route('privacy'),
        route('terms'),
        route('cookies'),
        route('security'),
        route('auth.register'),
    ];

    try {
        $posts = \App\Models\BlogPost::query()
            ->published()
            ->orderByDesc('published_at')
            ->limit(200)
            ->get(['slug', 'updated_at', 'published_at']);
        foreach ($posts as $post) {
            $urls[] = route('blog.show', $post->slug);
        }
    } catch (\Throwable $e) {
        // Blog table may be missing on fresh installs.
    }

    $body = '<?xml version="1.0" encoding="UTF-8"?>'
        .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    foreach (array_unique($urls) as $loc) {
        $body .= '<url><loc>'.e($loc).'</loc></url>';
    }
    $body .= '</urlset>';

    return response($body, 200, [
        'Content-Type' => 'application/xml; charset=UTF-8',
        'Cache-Control' => 'public, max-age=3600',
    ]);
})->name('sitemap');

Route::get('/serviceworker.js', function () {
    return response()->file(public_path('serviceworker.js'))
        ->header('Content-Type', 'application/javascript');
});

Route::get('/auth/register', RegisterTenantForm::class)
    ->name('auth.register');

Route::post('/paystack/webhook', [\App\Http\Controllers\PaystackController::class, 'webhook'])
    ->name('paystack.webhook')
    ->middleware('throttle:webhook');

Route::middleware([
    'web',
])
    ->prefix('admin')
    ->group(function () {
        //
    });


