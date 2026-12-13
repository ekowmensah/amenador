<?php
namespace Tests\Feature;

use App\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Pharmacy\Http\Controllers\DispensingController;
use Tests\TestCase;

class PharmacyTestUser extends User
{
    public function permitted_locations($business_id = null) { return $this->id == 3 ? [] : [1]; }
}

class PharmacyModuleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        app('url')->forceRootUrl('http://localhost');
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array']);
        DB::purge('sqlite');
        Schema::create('transactions', function (Blueprint $t) { $t->id(); $t->integer('business_id'); $t->integer('location_id'); $t->integer('contact_id')->nullable(); $t->string('type'); $t->string('status'); $t->string('invoice_no')->nullable(); });
        Schema::create('transaction_sell_lines', function (Blueprint $t) { $t->id(); $t->integer('transaction_id'); $t->integer('product_id'); $t->integer('variation_id'); $t->decimal('quantity'); $t->integer('lot_no_line_id')->nullable(); $t->integer('parent_sell_line_id')->nullable(); });
        Schema::create('products', function (Blueprint $t) { $t->id(); $t->integer('business_id'); $t->string('name'); $t->string('sku'); });
        Schema::create('business_locations', function (Blueprint $t) { $t->id(); $t->integer('business_id'); $t->string('name'); });
        Schema::create('contacts', function (Blueprint $t) { $t->id(); $t->string('name'); $t->softDeletes(); });
        Schema::create('purchase_lines', function (Blueprint $t) { $t->id(); $t->string('lot_number')->nullable(); $t->date('exp_date')->nullable(); });
        (require base_path('Modules/Pharmacy/Database/Migrations/2026_12_13_100000_create_pharmacy_tables.php'))->up();
        DB::table('business_locations')->insert([['id' => 1, 'business_id' => 1, 'name' => 'One'], ['id' => 2, 'business_id' => 1, 'name' => 'Other']]);
        DB::table('products')->insert(['id' => 1, 'business_id' => 1, 'name' => 'Test medicine', 'sku' => 'M1']);
        DB::table('transactions')->insert([['id' => 1, 'business_id' => 1, 'location_id' => 1, 'type' => 'sell', 'status' => 'final', 'invoice_no' => 'S1'], ['id' => 2, 'business_id' => 1, 'location_id' => 2, 'type' => 'sell', 'status' => 'final', 'invoice_no' => 'S2'], ['id' => 3, 'business_id' => 2, 'location_id' => 1, 'type' => 'sell', 'status' => 'final', 'invoice_no' => 'S3']]);
        DB::table('transaction_sell_lines')->insert([['id' => 1, 'transaction_id' => 1, 'product_id' => 1, 'variation_id' => 1, 'quantity' => 2], ['id' => 2, 'transaction_id' => 2, 'product_id' => 1, 'variation_id' => 1, 'quantity' => 1]]);
        Gate::swap(new \Illuminate\Auth\Access\Gate($this->app, function () { return auth()->user(); }));
        Gate::before(function ($user, $ability) { return $user->id == 1 || ($user->id == 2 && $ability === 'pharmacy.view'); });
        $this->app['view']->addNamespace('pharmacy', base_path('Modules/Pharmacy/Resources/views'));
        Route::middleware(['web', 'auth'])->prefix('_pharmacy-test')->group(function () {
            Route::get('/', [DispensingController::class, 'index'])->name('pharmacy.index');
            Route::post('/sales/{sale}', [DispensingController::class, 'save'])->name('pharmacy.save');
            Route::get('/sales/{sale}', [DispensingController::class, 'show'])->name('pharmacy.sale');
            Route::get('/sales/{sale}/label/{line}', [DispensingController::class, 'label'])->name('pharmacy.label');
            Route::post('/sales/{sale}/attachment', [DispensingController::class, 'upload'])->name('pharmacy.upload');
            Route::get('/sales/{sale}/attachment/{file}', [DispensingController::class, 'attachment'])->name('pharmacy.attachment');
        });
        app('router')->getRoutes()->refreshNameLookups();
    }
    private function login($id = 1, $business = 1): void
    {
        $user = new PharmacyTestUser; $user->id = $id; $user->business_id = $business; $user->exists = true;
        $this->actingAs($user)->withSession(['user' => ['business_id' => $business]]);
    }
    public function test_directions_require_explicit_confirmation_and_become_stale_when_sale_changes(): void
    {
        $this->login();
        $data = ['patient_name' => 'Patient', 'lines' => [1 => ['frequency' => 'Twice daily', 'patient_instruction' => 'Take as directed']]];
        $this->post('/_pharmacy-test/sales/1', $data)->assertRedirect();
        $this->get('/_pharmacy-test/sales/1/label/1')->assertForbidden();
        $data['lines'][1]['confirm'] = 1;
        $this->post('/_pharmacy-test/sales/1', $data)->assertRedirect();
        $this->get('/_pharmacy-test/sales/1/label/1')->assertOk()->assertSee('Take as directed');
        $this->assertSame(2, DB::table('pharmacy_direction_history')->where('sell_line_id', 1)->count());
        DB::table('transaction_sell_lines')->where('id', 1)->update(['quantity' => 3]);
        $this->get('/_pharmacy-test/sales/1/label/1')->assertStatus(409);
        $this->post('/_pharmacy-test/sales/1', ['lines' => [2 => ['patient_instruction' => 'Wrong sale']]])->assertStatus(422);
        $this->post('/_pharmacy-test/sales/2', $data)->assertNotFound();
        $this->post('/_pharmacy-test/sales/3', $data)->assertNotFound();
    }
    public function test_private_prescriptions_require_authorization_and_location_access(): void
    {
        Storage::fake('pharmacy_private'); $this->login();
        $file = UploadedFile::fake()->createWithContent('prescription.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF");
        $this->post('/_pharmacy-test/sales/1/attachment', ['prescription' => $file])->assertRedirect();
        $saved = DB::table('pharmacy_attachments')->first();
        Storage::disk('pharmacy_private')->assertExists($saved->path);
        $this->get('/_pharmacy-test/sales/1/attachment/'.$saved->id)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->login(2);
        $this->post('/_pharmacy-test/sales/1', ['patient_name' => 'Changed'])->assertForbidden();
        $this->post('/_pharmacy-test/sales/1/attachment', ['prescription' => $file])->assertForbidden();
        $this->login(3);
        $this->get('/_pharmacy-test/sales/1/attachment/'.$saved->id)->assertForbidden();
    }
    public function test_installer_runs_migrations_without_console_and_is_repeatable(): void
    {
        Schema::create('system', function (Blueprint $t) { $t->id(); $t->string('key'); $t->string('value')->nullable(); });
        config(['pharmacy.module_version' => '1.0.0']);
        $installer = app(\Modules\Pharmacy\Services\Installer::class);
        $installer->install();
        $installer->install();
        $this->assertSame('1.0.0', DB::table('system')->where('key', 'pharmacy_version')->value('value'));
        $this->assertSame(1, DB::table('migrations')->where('migration', '2026_12_13_100000_create_pharmacy_tables')->count());
    }
    public function test_pos_directions_are_matched_to_the_correct_line_and_saved_unconfirmed(): void
    {
        $this->login();
        DB::table('transaction_sell_lines')->insert(['id' => 3, 'transaction_id' => 1, 'product_id' => 1, 'variation_id' => 1, 'quantity' => 1]);
        $sale = \App\Transaction::findOrFail(1);
        $products = [
            ['product_id' => 1, 'variation_id' => 1, 'transaction_sell_lines_id' => 1],
            ['product_id' => 1, 'variation_id' => 1, 'pharmacy_direction' => 'Use as instructed'],
        ];
        app(\Modules\Pharmacy\Services\PosDirections::class)->save($sale, ['products' => $products]);
        $saved = DB::table('pharmacy_directions')->first();
        $this->assertSame(3, $saved->sell_line_id);
        $this->assertSame('Use as instructed', $saved->patient_instruction);
        $this->assertNull($saved->confirmed_at);
        $this->assertSame(1, DB::table('pharmacy_direction_history')->count());
        $this->login(2);
        try {
            app(\Modules\Pharmacy\Services\PosDirections::class)->save($sale, ['products' => $products]);
            $this->fail('A view-only user must not save directions.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(403, $e->getStatusCode()); }
    }
    public function test_module_views_compile(): void
    {
        foreach (glob(base_path('Modules/Pharmacy/Resources/views/*.blade.php')) as $path) {
            $compiled = \Illuminate\Support\Facades\Blade::compileString(file_get_contents($path));
            $this->assertNotEmpty(token_get_all($compiled, TOKEN_PARSE), basename($path));
        }
        $html = view('pharmacy::pos-link', ['view_data' => ['directions' => [], 'can_dispense' => true]])->render();
        $this->assertStringNotContainsString('@json', $html);
        $this->assertStringContainsString('pharmacy-pos-directions', $html);
    }
}
