<?php

namespace Tests\Feature;

use App\Http\Controllers\CustomerDisplayCompanionController;
use App\Services\CustomerDisplayCompanion;
use App\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CustomerDisplayCompanionTest extends TestCase
{
    private $companion;
    private $register;

    protected function setUp(): void
    {
        parent::setUp();
        app('url')->forceRootUrl('http://localhost');
        // Deliberately isolated from the application's live business database.
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array']);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $table) { $table->id(); $table->integer('business_id'); $table->softDeletes(); });
        Schema::create('business', function (Blueprint $table) { $table->id(); $table->string('name'); $table->text('common_settings')->nullable(); });
        (require database_path('migrations/2026_10_20_120000_create_customer_display_devices_table.php'))->up();
        Schema::table('customer_display_devices', function (Blueprint $table) { $table->unsignedInteger('location_id')->nullable(); });
        DB::table('users')->insert([['id' => 1, 'business_id' => 1], ['id' => 2, 'business_id' => 2]]);
        DB::table('business')->insert([['id' => 1, 'name' => 'First business', 'common_settings' => '{"pos_layout":"hardware"}'],
            ['id' => 2, 'name' => 'Second business', 'common_settings' => '{}']]);
        Gate::swap(new \Illuminate\Auth\Access\Gate($this->app, function () { return auth()->user(); }));
        Gate::before(function ($user) { return $user->id === 1; });
        Route::middleware(['web', 'auth'])->prefix('_display-test')->group(function () {
            Route::get('browser', [\App\Http\Controllers\SellPosController::class, 'customerDisplay']);
            foreach (['code', 'publish', 'status', 'revoke'] as $action) {
                Route::post($action, [CustomerDisplayCompanionController::class, $action]);
            }
        });
        $this->companion = app(CustomerDisplayCompanion::class);
        $this->register = str_repeat('a', 64);
    }

    public function test_user_who_can_edit_sales_can_use_customer_displays(): void
    {
        $this->login();
        Gate::swap(new \Illuminate\Auth\Access\Gate($this->app, function () { return auth()->user(); }));
        Gate::before(function ($user, $ability) { return $ability === 'sell.update'; });

        $this->postJson('/_display-test/status', ['register' => $this->register])->assertOk();
        $this->get('/_display-test/browser')->assertOk()->assertSee('display-layout-hardware');
    }

    private function login(): void
    {
        $this->actingAs(User::findOrFail(1))->withSession(['user' => ['business_id' => 1]]);
    }

    private function order(): array
    {
        return ['items' => [['name' => '<b>Item</b>', 'quantity' => '1.25', 'amount' => 'GH₵ 12.50']],
            'location' => 'Bar', 'subtotal' => 'GH₵ 12.50', 'total' => 'GH₵ 12.50', 'discount' => '0', 'tax' => '0',
            'adjustments' => '0', 'has_discount' => false, 'has_tax' => false, 'has_adjustments' => false];
    }

    public function test_pairing_is_expiring_single_use_and_only_hashes_credentials(): void
    {
        $this->login();
        $code = $this->postJson('/_display-test/code', ['register' => $this->register])->assertOk()->json('code');
        $pair = $this->postJson('/api/customer-display-companion/pair', ['code' => $code, 'name' => 'Front screen'])->assertOk()->json();
        $device = DB::table('customer_display_devices')->first();
        $this->assertSame(hash('sha256', $pair['token']), $device->token_hash);
        $this->assertNotSame($pair['token'], $device->token_hash);
        $this->postJson('/api/customer-display-companion/pair', ['code' => $code, 'name' => 'Replay'])->assertStatus(422);
        $expired = $this->companion->code(1, 1, $this->register);
        $this->travel(6)->minutes();
        $this->assertNull($this->companion->pair($expired, 'Expired'));
    }

    public function test_device_state_is_register_scoped_and_becomes_inactive_after_heartbeat_timeout(): void
    {
        $pair = $this->companion->pair($this->companion->code(1, 1, $this->register), 'Screen');
        $device = $this->companion->authenticate($pair['token']);
        $this->companion->publish(2, 2, $this->register, $this->order(), true);
        $this->companion->publish(1, 1, str_repeat('b', 64), $this->order(), true);
        $this->assertFalse($this->companion->state($device)['connected']);
        $this->companion->publish(1, 1, $this->register, $this->order(), true);
        $this->getJson('/api/customer-display-companion/state', ['Authorization' => 'Bearer '.$pair['token']])
            ->assertOk()->assertJsonPath('active', true)->assertJsonPath('order.items.0.quantity', '1.25');
        $this->travel(16)->seconds();
        $this->getJson('/api/customer-display-companion/state', ['Authorization' => 'Bearer '.$pair['token']])
            ->assertOk()->assertJsonPath('active', false)->assertJsonPath('order', null);
    }

    public function test_unauthenticated_and_revoked_devices_cannot_read_the_screen_or_order(): void
    {
        $this->getJson('/api/customer-display-companion/state')->assertUnauthorized();
        $this->getJson('/api/customer-display-companion/screen')->assertUnauthorized();
        $pair = $this->companion->pair($this->companion->code(1, 1, $this->register), 'Screen');
        $this->get('/api/customer-display-companion/screen', ['Authorization' => 'Bearer '.$pair['token']])
            ->assertOk()->assertSee('display-layout-hardware')->assertSee('First business');
        $this->login();
        $this->postJson('/_display-test/revoke', ['register' => str_repeat('b', 64), 'device_id' => $pair['device_id']])->assertNoContent();
        $this->assertNotNull($this->companion->authenticate($pair['token']));
        $this->postJson('/_display-test/revoke', ['register' => $this->register, 'device_id' => $pair['device_id']])->assertNoContent();
        $this->getJson('/api/customer-display-companion/state', ['Authorization' => 'Bearer '.$pair['token']])->assertUnauthorized();
    }

    public function test_pos_validates_orders_and_never_exposes_device_tokens_in_its_list(): void
    {
        $this->login();
        $pair = $this->companion->pair($this->companion->code(1, 1, $this->register), 'Screen');
        $this->postJson('/_display-test/publish', ['register' => $this->register, 'owner' => str_repeat('c', 64), 'active' => true, 'order' => $this->order()])->assertNoContent();
        $this->postJson('/_display-test/publish', ['register' => $this->register, 'owner' => str_repeat('d', 64), 'active' => true, 'order' => $this->order()])->assertStatus(409);
        $this->postJson('/_display-test/status', ['register' => $this->register])->assertOk()->assertDontSee($pair['token'])->assertDontSee('token_hash');
        $this->postJson('/_display-test/status', ['register' => str_repeat('b', 64)])->assertJsonCount(0, 'devices');
        $bad = $this->order(); $bad['items'][0]['name'] = str_repeat('x', 501);
        $this->postJson('/_display-test/publish', ['register' => $this->register, 'owner' => str_repeat('c', 64), 'active' => true, 'order' => $bad])->assertUnprocessable();
        $this->withSession(['user' => ['business_id' => 2]])->postJson('/_display-test/status', ['register' => $this->register])->assertForbidden();
    }

    public function test_deleted_cashier_invalidates_device_access(): void
    {
        $pair = $this->companion->pair($this->companion->code(1, 1, $this->register), 'Screen');
        DB::table('users')->where('id', 1)->delete();
        $this->getJson('/api/customer-display-companion/state', ['Authorization' => 'Bearer '.$pair['token']])->assertUnauthorized();
    }

    public function test_payment_summary_is_shared_with_the_paired_display_and_private_fields_are_rejected(): void
    {
        $this->login();
        $pair = $this->companion->pair($this->companion->code(1, 1, $this->register), 'Screen');
        $order = $this->order();
        $order['auto_scroll'] = false;
        $order['show_item_details'] = true;
        $order['items'][0]['sku'] = 'SKU-1';
        $order['items'][0]['lot_number'] = 'LOT-7';
        $order['items'][0]['expiry_date'] = '31/12/2027';
        $order['currency_symbol'] = '₵';
        $order['payment'] = ['state' => 'pending', 'entered' => '10.00', 'balance' => '2.50', 'change' => '0.00'];
        $payload = ['register' => $this->register, 'owner' => str_repeat('c', 64), 'active' => true, 'order' => $order];
        $this->postJson('/_display-test/publish', $payload)->assertNoContent();
        $this->getJson('/api/customer-display-companion/state', ['Authorization' => 'Bearer '.$pair['token']])
            ->assertOk()->assertJsonPath('order.payment.state', 'pending')->assertJsonPath('order.payment.balance', '2.50')->assertJsonPath('order.auto_scroll', false)->assertJsonPath('order.currency_symbol', '₵')->assertJsonPath('order.show_item_details', true)->assertJsonPath('order.items.0.expiry_date', '31/12/2027');

        $payload['order']['payment']['state'] = 'processing';
        $this->postJson('/_display-test/publish', $payload)->assertNoContent();
        $this->getJson('/api/customer-display-companion/state', ['Authorization' => 'Bearer '.$pair['token']])
            ->assertJsonPath('order.payment.state', 'processing');

        $payload['order']['payment']['state'] = 'complete';
        $payload['order']['payment']['fully_paid'] = false;
        $payload['order']['payment']['receipt'] = true;
        $this->postJson('/_display-test/publish', $payload)->assertNoContent();
        $this->getJson('/api/customer-display-companion/state', ['Authorization' => 'Bearer '.$pair['token']])
            ->assertJsonPath('order.payment.fully_paid', false)->assertJsonPath('order.payment.receipt', true);

        $payload['order']['payment']['card_number'] = '1234';
        $this->postJson('/_display-test/publish', $payload)->assertUnprocessable();
    }
}
