<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Sync / Provision Batch Size
    |--------------------------------------------------------------------------
    |
    | Maximum records processed per HTTP payload or DB chunk. Keeps memory and
    | request size bounded when tenants grow past 150k–200k+ rows. Pulls are
    | cursor-paginated and can resume across scheduled sync runs.
    |
    */

    'batch_size' => (int) env('SYNC_BATCH_SIZE', 500),

    /*
    |--------------------------------------------------------------------------
    | Sync HTTP Timeout (seconds)
    |--------------------------------------------------------------------------
    */

    'http_timeout' => (int) env('SYNC_HTTP_TIMEOUT', 90),

    /*
    |--------------------------------------------------------------------------
    | Max Pull Batches Per Sync Run
    |--------------------------------------------------------------------------
    |
    | Caps work per sync:run so a 200k+ backlog can resume on the next schedule
    | tick instead of timing out one long job. 0 = unlimited (until has_more=false).
    |
    */

    'max_pull_batches_per_run' => (int) env('SYNC_MAX_PULL_BATCHES_PER_RUN', 100),

    /*
    |--------------------------------------------------------------------------
    | Max Push Batches Per Sync Run
    |--------------------------------------------------------------------------
    |
    | Caps local→cloud push work per sync:run so a large offline backlog
    | (200k–300k) resumes across ticks instead of one endless run. 0 = unlimited.
    |
    */

    'max_push_batches_per_run' => (int) env('SYNC_MAX_PUSH_BATCHES_PER_RUN', 100),

    /*
    |--------------------------------------------------------------------------
    | Integrity Verify Interval (minutes)
    |--------------------------------------------------------------------------
    |
    | Full table fingerprints are expensive on large shops. On routine syncs,
    | skip verify unless this many minutes have passed (cloud-wins always runs).
    | Shared hosting / desktop both benefit — no Redis required.
    |
    */

    'integrity_verify_minutes' => (int) env('SYNC_INTEGRITY_VERIFY_MINUTES', 60),

    /*
    |--------------------------------------------------------------------------
    | Deep Integrity Interval (hours)
    |--------------------------------------------------------------------------
    |
    | Full row fingerprints are expensive at 200k–300k rows. Routine sync uses
    | a cheap count/max(updated_at) check; deep scans run on this interval
    | (or immediately when the cheap check fails).
    |
    */

    'integrity_deep_verify_hours' => (int) env('SYNC_INTEGRITY_DEEP_VERIFY_HOURS', 24),

    /*
    |--------------------------------------------------------------------------
    | Product Media Sync
    |--------------------------------------------------------------------------
    |
    | When false (default), product images are queued and drained in small
    | batches after row sync so 200k catalogs don't serialize thousands of
    | HTTP image transfers inside push/pull.
    |
    */

    'sync_media_inline' => (bool) env('SYNC_MEDIA_INLINE', false),

    'max_media_per_run' => (int) env('SYNC_MAX_MEDIA_PER_RUN', 25),

    /*
    |--------------------------------------------------------------------------
    | Schedule Sync On Server
    |--------------------------------------------------------------------------
    |
    | Desktop apps schedule sync locally. Keep false on shared hosting so
    | central cron does not queue useless sync:run jobs without a worker.
    |
    */

    'schedule_on_server' => (bool) env('SYNC_SCHEDULE_ON_SERVER', false),

    /*
    |--------------------------------------------------------------------------
    | Ops notes (200k–300k desktop shops)
    |--------------------------------------------------------------------------
    |
    | 1. Deploy tenant sync index migrations via /__migrate (or tenants:migrate).
    | 2. Desktop builds need Slice 1–2 code (push resume, provision checkpoint,
    |    WAL, cheap integrity, media queue).
    | 3. Run `php artisan sync:doctor` on a shop DB to verify indexes/queues.
    | 4. Production alerts: set SENTRY_LARAVEL_DSN and/or ERROR_WEBHOOK_URL.
    | 5. First install of a huge shop: expect multiple sync:run / provision
    |    retries; progress is checkpointed — do not wipe the local DB mid-way.
    | 6. Verify shops: php artisan sync:doctor --tenant=SHOP or --all-tenants.
    | 7. Large pull proof: SYNC_STRESS_TARGET=200000 php artisan test --group=sync-stress.
    |
    */

];
