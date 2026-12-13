<?php

namespace Tests\Feature;

use App\Http\Controllers\LiveDashboardController;
use App\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LiveDashboardTestUser extends User
{
    public function permitted_locations($business_id = null)
    {
        return $this->id === 3 ? [] : [1];
    }
}

class LiveDashboardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        app('url')->forceRootUrl('http://localhost');
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array']);
        DB::purge('sqlite');
        Schema::create('business_locations', function (Blueprint $t) { $t->id(); $t->integer('business_id'); $t->string('name'); });
        Schema::create('transactions', function (Blueprint $t) { $t->id(); $t->integer('business_id'); $t->integer('location_id'); $t->string('type'); $t->string('status'); $t->boolean('is_suspend')->default(false); $t->decimal('final_total', 12, 2); $t->dateTime('transaction_date'); $t->timestamp('created_at')->nullable(); $t->string('invoice_no')->nullable(); $t->string('ref_no')->nullable(); });
        Schema::create('products', function (Blueprint $t) { $t->id(); $t->integer('business_id'); $t->string('name'); $t->string('sku'); $t->boolean('enable_stock'); $t->boolean('is_inactive')->default(false); $t->decimal('alert_quantity')->nullable(); });
        Schema::create('product_locations', function (Blueprint $t) { $t->integer('product_id'); $t->integer('location_id'); });
        Schema::create('variations', function (Blueprint $t) { $t->id(); $t->integer('product_id'); $t->softDeletes(); });
        Schema::create('variation_location_details', function (Blueprint $t) { $t->id(); $t->integer('product_id'); $t->integer('location_id'); $t->integer('variation_id'); $t->decimal('qty_available'); });
        foreach (['transaction_sell_lines', 'purchase_lines', 'stock_adjustment_lines'] as $table) {
            Schema::create($table, function (Blueprint $t) { $t->id(); $t->integer('transaction_id'); $t->integer('product_id'); });
        }
        DB::table('business_locations')->insert([['id' => 1, 'business_id' => 1, 'name' => 'First'], ['id' => 2, 'business_id' => 1, 'name' => 'Restricted'], ['id' => 3, 'business_id' => 2, 'name' => 'Other business']]);
        DB::table('transactions')->insert([
            ['business_id' => 1, 'location_id' => 1, 'type' => 'sell', 'status' => 'final', 'is_suspend' => 0, 'final_total' => 100, 'transaction_date' => '2026-12-13 10:00:00'],
            ['business_id' => 1, 'location_id' => 1, 'type' => 'sell', 'status' => 'draft', 'is_suspend' => 0, 'final_total' => 900, 'transaction_date' => '2026-12-13 10:00:00'],
            ['business_id' => 1, 'location_id' => 1, 'type' => 'sell', 'status' => 'final', 'is_suspend' => 1, 'final_total' => 800, 'transaction_date' => '2026-12-13 10:00:00'],
            ['business_id' => 1, 'location_id' => 1, 'type' => 'purchase', 'status' => 'received', 'is_suspend' => 0, 'final_total' => 50, 'transaction_date' => '2026-12-13 11:00:00'],
            ['business_id' => 1, 'location_id' => 1, 'type' => 'expense', 'status' => 'final', 'is_suspend' => 0, 'final_total' => 20, 'transaction_date' => '2026-12-13 12:00:00'],
            ['business_id' => 1, 'location_id' => 2, 'type' => 'sell', 'status' => 'final', 'is_suspend' => 0, 'final_total' => 700, 'transaction_date' => '2026-12-13 10:00:00'],
            ['business_id' => 2, 'location_id' => 3, 'type' => 'sell', 'status' => 'final', 'is_suspend' => 0, 'final_total' => 600, 'transaction_date' => '2026-12-13 10:00:00'],
        ]);
        DB::table('products')->insert([['id' => 1, 'business_id' => 1, 'name' => 'Low', 'sku' => 'A', 'enable_stock' => 1, 'is_inactive' => 0, 'alert_quantity' => 5], ['id' => 2, 'business_id' => 1, 'name' => 'Empty', 'sku' => 'B', 'enable_stock' => 1, 'is_inactive' => 0, 'alert_quantity' => 3], ['id' => 3, 'business_id' => 1, 'name' => 'Restricted', 'sku' => 'C', 'enable_stock' => 1, 'is_inactive' => 0, 'alert_quantity' => 3]]);
        DB::table('product_locations')->insert([['product_id' => 1, 'location_id' => 1], ['product_id' => 1, 'location_id' => 1], ['product_id' => 2, 'location_id' => 1], ['product_id' => 3, 'location_id' => 2]]);
        DB::table('variations')->insert([['id' => 1, 'product_id' => 1], ['id' => 2, 'product_id' => 2], ['id' => 3, 'product_id' => 3]]);
        DB::table('variation_location_details')->insert([['product_id' => 1, 'location_id' => 1, 'variation_id' => 1, 'qty_available' => 2], ['product_id' => 3, 'location_id' => 2, 'variation_id' => 3, 'qty_available' => 1]]);
        DB::table('transaction_sell_lines')->insert([['transaction_id' => 1, 'product_id' => 1], ['transaction_id' => 1, 'product_id' => 2], ['transaction_id' => 2, 'product_id' => 1], ['transaction_id' => 3, 'product_id' => 1], ['transaction_id' => 6, 'product_id' => 3]]);
        DB::table('purchase_lines')->insert(['transaction_id' => 4, 'product_id' => 1]);
        DB::table('transactions')->insert(['id' => 8, 'business_id' => 1, 'location_id' => 1, 'type' => 'stock_adjustment', 'status' => 'received', 'is_suspend' => 0, 'final_total' => 0, 'transaction_date' => '2026-12-13 12:00:00']);
        DB::table('stock_adjustment_lines')->insert(['transaction_id' => 8, 'product_id' => 1]);
        Gate::swap(new \Illuminate\Auth\Access\Gate($this->app, function () { return auth()->user(); }));
        Gate::before(function ($user, $ability) { return $ability === 'live_dashboard.view' && $user->id !== 2; });
        Route::middleware(['web', 'auth'])->get('/_live-test', [LiveDashboardController::class, 'data']);
    }

    private function login($id = 1, $businessId = 1): void
    {
        $user = new LiveDashboardTestUser; $user->id = $id; $user->business_id = $businessId; $user->exists = true;
        $this->actingAs($user)->withSession(['user' => ['business_id' => $businessId]]);
    }

    public function test_totals_and_current_stock_are_scoped_and_update_on_next_poll(): void
    {
        $this->login();
        $params = '?start=2026-12-13&end=2026-12-13';
        $this->getJson('/_live-test'.$params)->assertOk()->assertJsonPath('totals.sell', 100)->assertJsonPath('totals.purchase', 50)
            ->assertJsonPath('totals.expense', 20)->assertJsonPath('totals.sales_count', 1)->assertJsonPath('stock.tracked', 2)
            ->assertJsonPath('stock.low', 1)->assertJsonPath('stock.out', 1)->assertJsonPath('series.10.sell', 100)
            ->assertJsonPath('stock_series.10.sell', 1)->assertJsonPath('stock_series.11.purchase', 1)->assertJsonPath('stock_series.12.stock_adjustment', 1);
        DB::table('transactions')->insert(['business_id' => 1, 'location_id' => 1, 'type' => 'sell', 'status' => 'final', 'is_suspend' => 0, 'final_total' => 25, 'transaction_date' => '2026-12-13 10:30:00']);
        $this->getJson('/_live-test'.$params)->assertOk()->assertJsonPath('totals.sell', 125)->assertJsonPath('totals.sales_count', 2);
        $this->getJson('/_live-test'.$params.'&location_id=2')->assertForbidden();
        $this->getJson('/_live-test?start=2020-01-01&end=2026-12-13')->assertStatus(422);
    }

    public function test_permission_and_empty_location_scope_are_enforced(): void
    {
        $this->login(2);
        $this->getJson('/_live-test?start=2026-12-13&end=2026-12-13')->assertForbidden();
        $this->login(3);
        $this->getJson('/_live-test?start=2026-12-13&end=2026-12-13')->assertOk()->assertJsonPath('totals.sell', 0)->assertJsonPath('stock.tracked', 0)->assertJsonPath('stock_series.10.sell', 0);
        $this->withSession(['user' => ['business_id' => 2]])->getJson('/_live-test?start=2026-12-13&end=2026-12-13')->assertForbidden();
    }
}
