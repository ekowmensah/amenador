<?php

namespace Modules\Storefront\Http\Controllers;

use App\BusinessLocation;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Modules\Storefront\Entities\StoreSetting;
use Modules\Storefront\Entities\StoreOrder;
use Modules\Storefront\Services\Catalog;
use Modules\Storefront\Services\Checkout;
use Modules\Storefront\Services\PaystackGateway;

class AdminController extends Controller
{
    protected function businessId(): int
    {
        $id = (int) (session('business.id') ?: session('user.business_id'));
        abort_unless($id && (auth()->user()->can('superadmin') || auth()->user()->can('manage_modules') || auth()->user()->hasRole('Admin#'.$id) || auth()->user()->can('storefront.manage')), 403);
        return $id;
    }

    protected function store(): StoreSetting
    {
        $id = $this->businessId();
        abort_unless(Schema::hasTable('storefront_settings'), 503, 'Install the Storefront module first.');
        return StoreSetting::where('business_id', $id)->firstOrFail();
    }

    public function settings(PaystackGateway $gateway)
    {
        $store = $this->store();
        $locations = BusinessLocation::where('business_id', $store->business_id)->where('is_active', 1)->get();
        $configured = $gateway->available($store);
        $selectedLocations = $store->availableLocations()->pluck('id')->all();
        return view('storefront::settings', compact('store', 'locations', 'configured', 'selectedLocations'));
    }

    public function save(Request $request)
    {
        $store = $this->store();
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('storefront_settings')->ignore($store->id)],
            'location_ids' => 'required|array|min:1',
            'location_ids.*' => ['required', 'integer', 'distinct', Rule::exists('business_locations', 'id')->where('business_id', $store->business_id)->where('is_active', 1)->whereNull('deleted_at')],
            'delivery_fee' => 'nullable|numeric|min:0|max:1000000',
            'delivery_area' => 'nullable|string|max:190',
            'payment_account_id' => ['nullable', Rule::exists('accounts', 'id')->where('business_id', $store->business_id)->whereNull('deleted_at')],
        ]);
        foreach (['enabled', 'allow_cash', 'enable_paystack', 'delivery_enabled'] as $field) { $data[$field] = $request->boolean($field); }
        if ($data['delivery_enabled'] && ! isset($data['delivery_fee'])) { return back()->withInput()->withErrors(['delivery_fee' => 'Enter a delivery charge in the system currency. Use 0 for free delivery.']); }
        if (! Schema::hasTable('storefront_locations')) { return back()->withInput()->withErrors(['location_ids' => 'Update the Storefront module before selecting locations.']); }
        $locationIds = $data['location_ids'];
        unset($data['location_ids']);
        $data['location_id'] = in_array($store->location_id, $locationIds) ? $store->location_id : $locationIds[0];
        \DB::transaction(function () use ($store, $data, $locationIds) {
            $store->update($data);
            $store->locations()->sync($locationIds);
        });
        return back()->with('status', ['success' => 1, 'msg' => 'Storefront settings saved.']);
    }

    public function orders(Catalog $catalog, Request $request)
    {
        $store = $this->store();
        app(\Modules\Storefront\Services\SaleSync::class)->reconcileDeletedSales($store->business_id);
        $deletedSales = $request->query('view') === 'deleted';
        $query = StoreOrder::with('transaction')->where('business_id', $store->business_id);
        $deletedSales ? $query->whereNotNull('sale_deleted_at') : $query->whereNull('sale_deleted_at');
        $orders = $query->latest()->paginate(25)->withQueryString();
        $canConfirm = app(\Modules\Storefront\Services\OrderWorkflow::class)->canConfirm($store->business_id);
        return view('storefront::orders', compact('store', 'orders', 'catalog', 'deletedSales', 'canConfirm'));
    }

    public function updateOrder(Request $request, int $id, Checkout $checkout)
    {
        $store = $this->store();
        $order = StoreOrder::where('business_id', $store->business_id)->findOrFail($id);
        app(\Modules\Storefront\Services\SaleSync::class)->refreshDeletion($order);
        abort_if($order->sale_deleted_at, 422, 'This order cannot be updated because its POS sale was deleted.');
        if ($request->input('action') === 'confirm') {
            abort_unless(app(\Modules\Storefront\Services\OrderWorkflow::class)->canConfirm($store->business_id), 403);
            $locations = auth()->user()->permitted_locations();
            abort_unless($locations === 'all' || in_array($order->location_id, $locations), 403);
            try {
                app(\Modules\Storefront\Services\SaleWriter::class)->confirm($order);
            } catch (\Illuminate\Validation\ValidationException $error) {
                throw $error;
            } catch (\Throwable $error) {
                report($error);
                return back()->withErrors(['order' => 'The sale could not be confirmed. No invoice or stock changes were saved. Check stock and POS accounting before trying again.']);
            }
            return back()->with('status', ['success' => 1, 'msg' => 'Order confirmed as a sale. Stock updated; existing payments retained.']);
        } elseif ($request->input('action') === 'retry' && $order->verified_at && ! $order->transaction_id) {
            $checkout->fulfilPaid($order);
        } else {
            $data = $request->validate(['fulfilment_status' => 'required|in:received,preparing,ready,out_for_delivery,completed,cancelled']);
            abort_unless($order->transaction_id, 422, 'Confirm payment and POS sale creation first.');
            abort_if($order->requiresConfirmation() && ! in_array($data['fulfilment_status'], ['received', 'cancelled'], true), 422, 'Confirm this sales order before preparing or delivering it.');
            abort_if($order->fulfilment === 'pickup' && $data['fulfilment_status'] === 'out_for_delivery', 422);
            $order->update($data);
        }
        return back()->with('status', ['success' => 1, 'msg' => 'Order updated.']);
    }
}
