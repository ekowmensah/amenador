<?php

// Exercises the real POS sale/payment/stock code and rolls every test record back.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
app('request')->setLaravelSession(app('session.store'));
$app->register(\Modules\Storefront\Providers\StorefrontServiceProvider::class);
if (! \Illuminate\Support\Facades\Route::has('storefront.index')) {
    require __DIR__.'/../Routes/web.php';
    app('router')->getRoutes()->refreshNameLookups();
    app('router')->getRoutes()->refreshActionLookups();
}

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Storefront\Entities\StoreSetting;
use Modules\Storefront\Services\Catalog;
use Modules\Storefront\Services\Checkout;

$store = StoreSetting::where('business_id', config('storefront.default_business_id'))->firstOrFail();
$catalog = app(Catalog::class);
$products = $catalog->products($store);
$product = $products->first(function ($item) use ($store) {
    return $item['available'] && App\VariationLocationDetails::where('variation_id', $item['id'])->where('location_id', $store->location_id)->value('qty_available') >= 3;
});
if (! $product) { throw new RuntimeException('This test needs one stocked item with at least three available units.'); }
$input = ['name' => 'Storefront rollback test', 'email' => 'storefront-test@example.invalid', 'phone' => '0240000000', 'fulfilment' => 'pickup'];
$stockQuery = App\VariationLocationDetails::where('variation_id', $product['id'])->where('location_id', $store->location_id);
$before = (float) $stockQuery->value('qty_available');
$ordersBefore = Modules\Storefront\Entities\StoreOrder::count();
$finalSalesBefore = App\Transaction::where('business_id', $store->business_id)->where('type', 'sell')->where('status', 'final')->count();
$failed = false;
DB::beginTransaction();
try {
    $cash = app(Checkout::class)->place($store, [$product['id'] => 1], $input + ['payment_method' => 'cash', 'checkout_key' => (string) Str::uuid()]);
    $sale = App\Transaction::findOrFail($cash->transaction_id);
    if ($cash->status !== 'placed' || $sale->type !== 'sales_order' || $sale->status !== 'ordered' || $sale->payment_status !== 'due' || $sale->sell_lines()->count() !== 1) {
        throw new RuntimeException('Cash checkout did not create an Ordered, unpaid sales order.');
    }
    config(['storefront.paystack_secret' => 'sk_test_fixture']);
    $store->enable_paystack = true;
    $online = app(Checkout::class)->place($store, [$product['id'] => 1], $input + ['payment_method' => 'paystack', 'checkout_key' => (string) Str::uuid()]);
    Http::fake(['*' => Http::response(['status' => true, 'data' => ['id' => 'storefront-integration-test', 'reference' => $online->reference, 'status' => 'success', 'amount' => (int) $online->total_minor, 'currency' => $online->currency, 'customer' => ['email' => $input['email']], 'domain' => 'test']])]);
    $stockQuery->update(['qty_available' => 0]);
    $online = app(Checkout::class)->confirm($online);
    $sale = App\Transaction::find($online->transaction_id);
    if ($online->status !== 'paid' || ! $sale || $sale->type !== 'sales_order' || $sale->status !== 'ordered' || $sale->payment_status !== 'paid' || $sale->payment_lines()->count() !== 1) {
        throw new RuntimeException('Verified online payment did not create an Ordered sales order with one payment.');
    }
    $stockQuery->update(['qty_available' => $before]);
    app(Checkout::class)->confirm($online);
    if ($sale->payment_lines()->count() !== 1) { throw new RuntimeException('Duplicate confirmation created another payment.'); }
    $store->delivery_enabled = true;
    $store->delivery_fee = 15;
    $deliveryInput = array_merge($input, ['fulfilment' => 'delivery', 'address' => 'Test street', 'city' => 'Test city', 'payment_method' => 'cash', 'checkout_key' => (string) Str::uuid()]);
    $delivery = app(Checkout::class)->place($store, [$product['id'] => 1], $deliveryInput);
    if ((int) $delivery->delivery_minor !== 1500 || abs((float) App\Transaction::findOrFail($delivery->transaction_id)->shipping_charges - 15) > 0.001) {
        throw new RuntimeException('Delivery charge was not included in the POS sale.');
    }
    if ((float) $stockQuery->value('qty_available') !== $before || App\Transaction::where('business_id', $store->business_id)->where('type', 'sell')->where('status', 'final')->count() !== $finalSalesBefore) {
        throw new RuntimeException('Unconfirmed orders changed stock or final sales totals.');
    }
    auth()->setUser(App\User::findOrFail($store->business->owner_id));
    $unconfirmed = app(Checkout::class)->place($store, [$product['id'] => 1], $input + ['payment_method' => 'cash', 'checkout_key' => (string) Str::uuid()]);
    $deleteOrdered = app(App\Utils\TransactionUtil::class)->deleteSale($store->business_id, $unconfirmed->transaction_id);
    if (empty($deleteOrdered['success']) || ! $unconfirmed->fresh()->sale_deleted_at || (float) $stockQuery->value('qty_available') !== $before) {
        throw new RuntimeException('Deleting an unconfirmed order changed stock or failed to archive it.');
    }
    // Stock can sell out after checkout: confirmation must fail without changing the order/payment.
    $stockQuery->update(['qty_available' => 0]);
    try {
        app(Modules\Storefront\Services\SaleWriter::class)->confirm($online);
        throw new RuntimeException('Out-of-stock order confirmation succeeded.');
    } catch (Illuminate\Validation\ValidationException $expected) {}
    if ($online->fresh()->transaction->type !== 'sales_order' || $online->fresh()->transaction->payment_lines()->count() !== 1) {
        throw new RuntimeException('Failed confirmation changed the paid order or its payment.');
    }
    $stockQuery->update(['qty_available' => $before]);
    $paymentId = $online->transaction->payment_lines()->firstOrFail()->id;
    $oldOrderNumber = $online->transaction->invoice_no;
    $editedLine = $cash->fresh()->transaction->sell_lines()->firstOrFail();
    $originalPrice = $editedLine->unit_price_inc_tax;
    $editedLine->update(['unit_price_inc_tax' => $originalPrice + 1]);
    try {
        app(Modules\Storefront\Services\SaleWriter::class)->confirm($cash);
        throw new RuntimeException('Edited storefront sales order was confirmed.');
    } catch (Illuminate\Validation\ValidationException $expected) {}
    $editedLine->update(['unit_price_inc_tax' => $originalPrice]);
    $originalProductUtil = app(App\Utils\ProductUtil::class);
    $failingProductUtil = Mockery::mock(App\Utils\ProductUtil::class);
    $failingProductUtil->shouldReceive('decreaseProductQuantity')->andReturnUsing(function ($productId, $variationId, $locationId, $quantity) use ($originalProductUtil) {
        $originalProductUtil->decreaseProductQuantity($productId, $variationId, $locationId, $quantity);
        throw new RuntimeException('Simulated confirmation failure after stock deduction');
    });
    app()->instance(App\Utils\ProductUtil::class, $failingProductUtil);
    try {
        app(Modules\Storefront\Services\SaleWriter::class)->confirm($online);
        throw new RuntimeException('Confirmation failure was not triggered.');
    } catch (RuntimeException $expected) {
        if ($expected->getMessage() !== 'Simulated confirmation failure after stock deduction') { throw $expected; }
    } finally { app()->instance(App\Utils\ProductUtil::class, $originalProductUtil); }
    if ((float) $stockQuery->value('qty_available') !== $before || $online->fresh()->transaction->type !== 'sales_order'
        || $online->fresh()->transaction->invoice_no !== $oldOrderNumber || $online->fresh()->transaction->payment_lines()->first()->id !== $paymentId) {
        throw new RuntimeException('Failed conversion did not roll back invoice, payment and stock together.');
    }
    foreach ([$cash, $online, $delivery] as $ordered) {
        app(Modules\Storefront\Services\SaleWriter::class)->confirm($ordered);
        app(Modules\Storefront\Services\SaleWriter::class)->confirm($ordered->fresh());
        if ($ordered->fresh()->transaction->type !== 'sell' || $ordered->fresh()->transaction->status !== 'final' || $ordered->fresh()->fulfilment_status !== 'preparing') {
            throw new RuntimeException('Staff confirmation did not create a final sale and start preparation.');
        }
    }
    if ($online->fresh()->transaction->payment_lines()->count() !== 1 || $online->fresh()->transaction->payment_lines()->first()->id !== $paymentId
        || $online->fresh()->transaction->ref_no !== $oldOrderNumber || $online->fresh()->transaction->invoice_no === $oldOrderNumber) {
        throw new RuntimeException('Confirmation duplicated a payment or lost the original sales order number.');
    }
    if (App\Transaction::where('business_id', $store->business_id)->where('type', 'sell')->where('status', 'final')->count() !== $finalSalesBefore + 3) {
        throw new RuntimeException('Confirmation retries created duplicate sales.');
    }
    echo "PASS: Ordered sales orders, no premature stock/revenue, stock recheck, staff confirmation, preserved payment, idempotent conversion, safe unconfirmed deletion.\n";
    $deliverySale = App\Transaction::findOrFail($delivery->transaction_id);
    $deliverySale->update(['shipping_status' => 'shipped']);
    if ($delivery->fresh()->fulfilment_status !== 'out_for_delivery') { throw new RuntimeException('Sales shipping update did not reach tracking.'); }
    $delivery->refresh()->update(['fulfilment_status' => 'completed']);
    if ($deliverySale->fresh()->shipping_status !== 'delivered' || $deliverySale->fresh()->payment_status !== 'due') {
        throw new RuntimeException('Order progress did not update shipping independently of payment.');
    }
    $util = new Modules\Storefront\Services\GuestTransactionUtil();
    $util->storeBusinessId = $store->business_id;
    $util->createOrUpdatePaymentLines($deliverySale, [['amount' => $delivery->total_minor / 100, 'method' => 'cash', 'paid_on' => now()->toDateTimeString()]], $store->business_id, $store->business->owner_id, false);
    $util->updatePaymentStatus($deliverySale->id);
    if ($delivery->fresh()->status !== 'paid') { throw new RuntimeException('POS cash collection did not update storefront payment.'); }
    echo "PASS: sales shipping, order shipping, and real cash payment collection synchronization.\n";
    if (abs((float) $stockQuery->value('qty_available') - ($before - 3)) > 0.001) { throw new RuntimeException('Stock was not deducted exactly once per order.'); }
    auth()->setUser(App\User::findOrFail($store->business->owner_id));
    $deleted = app(App\Utils\TransactionUtil::class)->deleteSale($store->business_id, $cash->transaction_id);
    if (empty($deleted['success']) || ! $cash->fresh()->sale_deleted_at || $cash->fresh()->fulfilment_status !== 'cancelled') {
        throw new RuntimeException('Deleting a real POS sale did not archive and cancel its storefront order.');
    }
    if (abs((float) $stockQuery->value('qty_available') - ($before - 2)) > 0.001) {
        throw new RuntimeException('POS deletion did not restore stock exactly once.');
    }
    echo "PASS: normal POS sale deletion archives the storefront order and restores stock.\n";
    $deletedPaid = app(App\Utils\TransactionUtil::class)->deleteSale($store->business_id, $online->transaction_id);
    if (empty($deletedPaid['success']) || ! $online->fresh()->sale_deleted_at || $online->fresh()->status !== 'paid' || ! $online->fresh()->verified_at) {
        throw new RuntimeException('Paid sale deletion did not retain the verified storefront payment record.');
    }
    if (abs((float) $stockQuery->value('qty_available') - ($before - 1)) > 0.001) { throw new RuntimeException('Paid sale deletion did not restore stock exactly once.'); }
    echo "PASS: paid sale deletion retains the original verified payment information.\n";
    echo "PASS: real POS cash sale, verified online sale, payment line, duplicate confirmation, delivery fee, stock deduction.\n";
} catch (Throwable $error) {
    $failed = true;
    fwrite(STDERR, get_class($error).': '.$error->getMessage().PHP_EOL);
} finally {
    DB::rollBack();
}
if ((float) $stockQuery->value('qty_available') !== $before || Modules\Storefront\Entities\StoreOrder::count() !== $ordersBefore
    || App\Transaction::where('business_id', $store->business_id)->where('type', 'sell')->where('status', 'final')->count() !== $finalSalesBefore) {
    throw new RuntimeException('Rollback verification failed.');
}
echo "Rollback verified: no test orders or stock changes retained.\n";
exit($failed ? 1 : 0);
