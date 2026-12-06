<?php

use App\Models\Tenants\Category;
use App\Models\Tenants\Member;
use App\Models\Tenants\Product;
use App\Models\Tenants\User;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

/**
 * Mixed POS pull proof: categories → products → sellings → selling_details across pages.
 * Keeps counts CI-friendly while exercising multi-table cursors and heavy-table page caps.
 */
const MULTI_PRODUCTS = 40;
const MULTI_SELLINGS = 120;
const MULTI_DETAILS_PER_SELLING = 3; // 360 detail rows

function ensureSyncColumns(string $table): void
{
    if (! Schema::hasTable($table)) {
        return;
    }
    if (! Schema::hasColumn($table, 'sync_id')) {
        Schema::table($table, function ($blueprint) {
            $blueprint->uuid('sync_id')->nullable();
        });
    }
    if (! Schema::hasColumn($table, 'is_synced')) {
        Schema::table($table, function ($blueprint) {
            $blueprint->boolean('is_synced')->default(false);
        });
    }
}

function stampSynced(string $table): void
{
    if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'sync_id')) {
        return;
    }

    DB::table($table)->orderBy('id')->chunkById(200, function ($rows) use ($table) {
        foreach ($rows as $row) {
            DB::table($table)->where('id', $row->id)->update([
                'sync_id' => $row->sync_id ?: (string) Str::uuid(),
                'is_synced' => true,
                'updated_at' => now()->toDateTimeString(),
            ]);
        }
    });
}

it('pulls a multi-table POS dataset across cursor pages with meta', function () {
    ensureSyncColumns('categories');
    ensureSyncColumns('products');
    ensureSyncColumns('sellings');
    ensureSyncColumns('selling_details');

    $category = Category::factory()->create(['name' => 'Sync Cat']);
    stampSynced('categories');

    $products = Product::factory()->count(MULTI_PRODUCTS)->create([
        'category_id' => $category->id,
    ]);
    stampSynced('products');

    $member = Member::factory()->create();
    stampSynced('members');

    $productIds = $products->pluck('id')->all();
    $now = now()->toDateTimeString();
    $sellingRows = [];
    for ($n = 1; $n <= MULTI_SELLINGS; $n++) {
        $sellingRows[] = [
            'member_id' => $member->id,
            'date' => now()->toDateString(),
            'code' => sprintf('SYNCSELL%05d', $n),
            'payed_money' => 3000,
            'money_changes' => 0,
            'total_price' => 3000,
            'total_qty' => MULTI_DETAILS_PER_SELLING,
            'created_at' => $now,
            'updated_at' => $now,
            'sync_id' => (string) Str::uuid(),
            'is_synced' => true,
        ];
    }
    foreach (array_chunk($sellingRows, 50) as $chunk) {
        DB::table('sellings')->insert($chunk);
    }

    $sellingIds = DB::table('sellings')->orderBy('id')->pluck('id')->all();
    $detailRows = [];
    foreach ($sellingIds as $sellingId) {
        for ($i = 0; $i < MULTI_DETAILS_PER_SELLING; $i++) {
            $detailRows[] = [
                'selling_id' => $sellingId,
                'product_id' => $productIds[array_rand($productIds)],
                'price' => 1000,
                'qty' => 1,
                'created_at' => $now,
                'updated_at' => $now,
                'sync_id' => (string) Str::uuid(),
                'is_synced' => true,
            ];
        }
    }
    foreach (array_chunk($detailRows, 100) as $chunk) {
        DB::table('selling_details')->insert($chunk);
    }

    expect(DB::table('products')->count())->toBe(MULTI_PRODUCTS)
        ->and(DB::table('sellings')->count())->toBe(MULTI_SELLINGS)
        ->and(DB::table('selling_details')->count())->toBe(MULTI_SELLINGS * MULTI_DETAILS_PER_SELLING);

    $user = User::first();
    $token = $user->createToken('Kipit Desktop Multi', ['desktop-sync'])->plainTextToken;

    $pulled = [
        'products' => 0,
        'sellings' => 0,
        'selling_details' => 0,
    ];
    $pages = 0;
    $cursor = null;
    $sawMeta = false;

    do {
        $query = [
            'last_sync_time' => '2000-01-01 00:00:00',
            // Large enough to cross tables; server still halves pages for selling_details.
            'limit' => 500,
        ];
        if ($cursor) {
            $query['cursor'] = $cursor;
        }

        $response = actingAs($user, 'sanctum')
            ->withToken($token)
            ->getJson('/api/sync/pull?'.http_build_query($query));

        $response->assertStatus(Response::HTTP_OK)
            ->assertJsonPath('status', 'success');

        if ($response->json('meta.rows') !== null) {
            $sawMeta = true;
        }

        foreach (array_keys($pulled) as $table) {
            $pulled[$table] += count($response->json('sync_data.'.$table, []) ?? []);
        }

        $pages++;
        $hasMore = (bool) $response->json('has_more', false);
        $cursor = $response->json('next_cursor');
        expect($pages)->toBeLessThan(200);
    } while ($hasMore);

    expect($sawMeta)->toBeTrue()
        ->and($pages)->toBeGreaterThan(1)
        ->and($pulled['products'])->toBe(MULTI_PRODUCTS)
        ->and($pulled['sellings'])->toBe(MULTI_SELLINGS)
        ->and($pulled['selling_details'])->toBe(MULTI_SELLINGS * MULTI_DETAILS_PER_SELLING);
})->group('sync-scale');

it('has composite sync indexes on hot POS tables after tenant migrate', function () {
    foreach (['members', 'products', 'sellings', 'selling_details'] as $table) {
        if (! Schema::hasTable($table)) {
            continue;
        }

        expect(Schema::hasIndex($table, $table.'_updated_at_id_index'))->toBeTrue();

        if (Schema::hasColumn($table, 'is_synced')) {
            expect(Schema::hasIndex($table, $table.'_is_synced_id_index'))->toBeTrue();
        }
    }
})->group('sync-scale');
