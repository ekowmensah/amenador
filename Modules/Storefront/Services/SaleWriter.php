<?php

namespace Modules\Storefront\Services;

use App\Business;
use App\Contact;
use App\Transaction;
use App\Utils\ProductUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Storefront\Entities\StoreOrder;
use Modules\Storefront\Entities\StoreSetting;

class SaleWriter
{
    public function create(StoreOrder $order, StoreSetting $store, bool $paid): void
    {
        if ($order->transaction_id) { return; }
        if ($store->business->currency->code !== $order->currency) {
            throw new \RuntimeException('The business currency changed after this order was placed.');
        }
        if (! $store->location || ! $store->location->is_active || $store->location->business_id != $order->business_id) {
            throw new \RuntimeException('The order fulfilment location is no longer available.');
        }
        $business = Business::where('id', $order->business_id)->lockForUpdate()->firstOrFail();
        $util = new GuestTransactionUtil();
        $util->storeBusinessId = $business->id;
        $customer = $order->customer;
        // Never overwrite a registered customer's profile based on a guest-supplied email.
        $contact = Contact::create([
            'business_id' => $business->id, 'type' => 'customer', 'contact_type' => 'individual',
            'name' => $customer['name'], 'first_name' => $customer['name'],
            'email' => $customer['email'], 'mobile' => $customer['phone'],
            'address_line_1' => $customer['address'] ?? null, 'city' => $customer['city'] ?? null,
            'created_by' => $business->owner_id, 'contact_status' => 'active',
            'contact_id' => $order->reference, 'is_default' => 0,
        ]);
        $base = 0;
        $tax = 0;
        $lines = [];
        foreach ($order->items as $item) {
            $base += $item['base_minor'] * $item['quantity'];
            $tax += ($item['price_minor'] - $item['base_minor']) * $item['quantity'];
            $lines[] = [
                'product_id' => $item['product_id'], 'variation_id' => $item['variation_id'],
                'quantity' => $item['quantity'], 'unit_price' => $item['base_minor'] / 100,
                'unit_price_inc_tax' => $item['price_minor'] / 100,
                'item_tax' => ($item['price_minor'] - $item['base_minor']) / 100,
                'tax_id' => $item['tax_id'], 'enable_stock' => $item['enable_stock'],
            ];
        }
        $input = [
            'type' => 'sales_order', 'status' => 'ordered', 'contact_id' => $contact->id,
            'location_id' => $order->location_id, 'transaction_date' => now()->toDateTimeString(),
            'final_total' => $order->total_minor / 100, 'discount_amount' => 0,
            'source' => 'storefront', 'is_direct_sale' => 1,
            'sale_note' => 'Online order '.$order->reference.($order->notes ? "\n".$order->notes : ''),
            'shipping_charges' => $order->delivery_minor / 100,
            'shipping_details' => ucfirst($order->fulfilment).' — '.$customer['phone'],
            'shipping_address' => $order->fulfilment === 'delivery' ? ($customer['address'].', '.$customer['city']) : null,
            'shipping_status' => 'ordered',
            'delivered_to' => $customer['name'],
        ];
        // Sales orders do not allocate stock or contribute to completed sales.
        DB::table('invoice_schemes')->where('business_id', $business->id)->lockForUpdate()->get();
        $sale = $util->createSellTransaction($business->id, $input, ['total_before_tax' => $base / 100, 'tax' => $tax / 100], $business->owner_id, false);
        $util->createOrUpdateSellLines($sale, $lines, $order->location_id, false, null, [], false);
        if ($paid) {
            $util->createOrUpdatePaymentLines($sale, [[
                'amount' => $order->total_minor / 100, 'method' => 'card',
                'card_transaction_number' => $order->reference,
                'note' => 'Paystack — '.$order->reference,
                'paid_on' => $order->verified_at->toDateTimeString(),
                'account_id' => $store->payment_account_id,
            ]], $business->id, $business->owner_id, false);
        }
        $sale->payment_status = $paid ? 'paid' : 'due';
        $sale->save();
        $order->transaction_id = $sale->id;
        $order->status = $paid ? 'paid' : 'placed';
        $order->review_reason = null;
        $order->save();
    }

    public function confirm(StoreOrder $order): Transaction
    {
        return DB::transaction(function () use ($order) {
            $business = Business::where('id', $order->business_id)->lockForUpdate()->firstOrFail();
            $locked = StoreOrder::where('business_id', $business->id)->where('id', $order->id)->lockForUpdate()->firstOrFail();
            if ($locked->sale_deleted_at || $locked->fulfilment_status === 'cancelled' || ! $locked->transaction_id) {
                throw ValidationException::withMessages(['order' => 'This order cannot be confirmed.']);
            }
            $sale = Transaction::where('business_id', $business->id)->where('source', 'storefront')->where('id', $locked->transaction_id)->lockForUpdate()->firstOrFail();
            // Keep the same transaction/payment IDs so retries never duplicate an invoice or deposit.
            if ($sale->type === 'sell' && $sale->status === 'final') { return $sale; }
            if ($sale->type !== 'sales_order' || $sale->status !== 'ordered') {
                throw ValidationException::withMessages(['order' => 'Only an Ordered storefront sales order can be confirmed.']);
            }
            $store = StoreSetting::where('business_id', $business->id)->firstOrFail();
            $store->location_id = $locked->location_id;
            if (! $store->location || ! $store->location->is_active || $store->location->business_id != $business->id
                || $store->business->currency->code !== $locked->currency) {
                throw ValidationException::withMessages(['order' => 'Check the order location and business currency before confirming.']);
            }
            $this->assertOriginalOrder($sale, $locked);
            DB::table('variation_location_details')->where('location_id', $locked->location_id)
                ->whereIn('variation_id', array_column($locked->items, 'variation_id'))->orderBy('variation_id')->lockForUpdate()->get();
            $quote = app(Catalog::class)->quote($store, array_column($locked->items, 'quantity', 'variation_id'), true);
            $util = new GuestTransactionUtil();
            $util->storeBusinessId = $business->id;
            DB::table('invoice_schemes')->where('business_id', $business->id)->lockForUpdate()->get();
            $original = $sale->replicate();
            $sale->ref_no = $sale->invoice_no;
            $sale->invoice_no = $util->getInvoiceNumber($business->id, 'final', $locked->location_id);
            $sale->type = 'sell';
            $sale->status = 'final';
            $sale->transaction_date = now();
            $sale->save();
            foreach ($quote['items'] as $item) {
                if ($item['enable_stock']) {
                    app(ProductUtil::class)->decreaseProductQuantity($item['product_id'], $item['variation_id'], $locked->location_id, $item['quantity']);
                }
            }
            $hadBusiness = session()->has('business');
            $previous = session()->get('business');
            session()->put('business', $business);
            try {
                $util->mapPurchaseSell(['id' => $business->id, 'location_id' => $locked->location_id,
                    'accounting_method' => $business->accounting_method, 'pos_settings' => ['allow_overselling' => false]], $sale->sell_lines, 'purchase');
                $util->activityLog($sale, 'storefront_order_confirmed', $original);
            } finally {
                if ($hadBusiness) { session()->put('business', $previous); }
                else { session()->forget('business'); }
            }
            $locked->update(['fulfilment_status' => 'preparing']);
            return $sale->fresh();
        }, 3);
    }

    private function assertOriginalOrder(Transaction $sale, StoreOrder $order): void
    {
        $actual = $sale->sell_lines()->get();
        $expected = collect($order->items)->keyBy('variation_id');
        $valid = $actual->count() === $expected->count() && $sale->location_id == $order->location_id
            && Catalog::minor($sale->final_total) === (int) $order->total_minor
            && Catalog::minor($sale->shipping_charges) === (int) $order->delivery_minor
            && Catalog::minor($sale->total_before_tax) === $expected->sum(fn ($item) => $item['base_minor'] * $item['quantity'])
            && Catalog::minor($sale->tax_amount) === $expected->sum(fn ($item) => ($item['price_minor'] - $item['base_minor']) * $item['quantity'])
            && (float) $sale->discount_amount === 0.0
            && Contact::where('business_id', $order->business_id)->where('id', $sale->contact_id)->exists();
        foreach ($actual as $line) {
            $item = $expected->get($line->variation_id);
            $valid = $valid && $item && $line->product_id == $item['product_id']
                && (float) $line->quantity === (float) $item['quantity']
                && (float) $line->so_quantity_invoiced === 0.0
                && $line->tax_id == $item['tax_id']
                && (float) $line->line_discount_amount === 0.0
                && ! $line->parent_sell_line_id
                && Catalog::minor($line->item_tax) === (int) ($item['price_minor'] - $item['base_minor'])
                && Catalog::minor($line->unit_price_inc_tax) === (int) $item['price_minor']
                && Catalog::minor($line->unit_price) === (int) $item['base_minor'];
        }
        if (! $valid) {
            throw ValidationException::withMessages(['order' => 'The sales order was edited. Restore its original items and totals before confirming the storefront order.']);
        }
    }
}
