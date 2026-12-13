<?php

namespace App\Http\Controllers;

use App\Business;
use App\BusinessLocation;
use App\Services\CustomerDisplayCompanion;
use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerDisplayCompanionController extends Controller
{
    private function register(Request $request): array
    {
        $business = (int) $request->session()->get('user.business_id');
        abort_unless($business && (int) $request->user()->business_id === $business, 403);
        abort_unless($request->user()->can('superadmin') || $request->user()->can('sell.create') ||
            $request->user()->can('sell.update') || $request->user()->can('edit_pos_payment') ||
            (app(ModuleUtil::class)->hasThePermissionInSubscription($business, 'repair_module') &&
                ($request->user()->can('repair.create') || $request->user()->can('repair.update'))), 403);
        $request->validate(['register' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/']]);

        return [$business, (int) $request->user()->id, $request->input('register')];
    }

    public function status(Request $request, CustomerDisplayCompanion $companion)
    {
        $scope = $this->register($request);

        return response()->json(['devices' => $companion->devices(...$scope)
            ->get(['id', 'name', 'last_seen_at'])])->header('Cache-Control', 'no-store');
    }

    public function code(Request $request, CustomerDisplayCompanion $companion)
    {
        $scope = $this->register($request);
        $data = $request->validate(['location_id' => 'nullable|integer']);
        $location = $data['location_id'] ?? null;
        if ($location) {
            $permitted = $request->user()->permitted_locations();
            abort_unless($permitted === 'all' || in_array($location, $permitted), 403);
            BusinessLocation::where('business_id', $scope[0])->findOrFail($location);
        }
        return response()->json(['code' => $companion->code($scope[0], $scope[1], $scope[2], $location), 'expires_in' => 300])
            ->header('Cache-Control', 'no-store');
    }

    public function publish(Request $request, CustomerDisplayCompanion $companion)
    {
        $scope = $this->register($request);
        $data = $request->validate([
            'owner' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'active' => 'required|boolean', 'order' => 'required|array:items,location,subtotal,total,discount,tax,adjustments,has_discount,has_tax,has_adjustments,payment,auto_scroll,currency_symbol,show_item_details',
            'order.items' => 'present|array|max:250',
            'order.items.*' => 'array:name,quantity,amount,sku,lot_number,expiry_date',
            'order.items.*.name' => 'required|string|max:500',
            'order.items.*.quantity' => 'required|string|max:80',
            'order.items.*.amount' => 'required|string|max:80',
            'order.items.*.sku' => 'sometimes|string|max:191',
            'order.items.*.lot_number' => 'sometimes|string|max:191',
            'order.items.*.expiry_date' => 'sometimes|string|max:80',
            'order.location' => 'nullable|string|max:200',
            'order.subtotal' => 'required|string|max:80', 'order.total' => 'required|string|max:80',
            'order.discount' => 'required|string|max:80', 'order.tax' => 'required|string|max:80',
            'order.adjustments' => 'required|string|max:80',
            'order.has_discount' => 'required|boolean', 'order.has_tax' => 'required|boolean',
            'order.has_adjustments' => 'required|boolean',
            'order.auto_scroll' => 'sometimes|boolean',
            'order.show_item_details' => 'sometimes|boolean',
            'order.currency_symbol' => 'sometimes|string|max:20',
            'order.payment' => 'sometimes|array:state,entered,balance,change,fully_paid,receipt',
            'order.payment.state' => 'required_with:order.payment|in:pending,processing,complete,failed,unconfirmed',
            'order.payment.entered' => 'required_with:order.payment|string|max:80',
            'order.payment.balance' => 'required_with:order.payment|string|max:80',
            'order.payment.change' => 'required_with:order.payment|string|max:80',
            'order.payment.fully_paid' => 'required_if:order.payment.state,complete|boolean',
            'order.payment.receipt' => 'sometimes|boolean',
        ]);
        $companion->publish(...array_merge($scope, [$data['order'], (bool) $data['active'], $data['owner']]));

        return response()->noContent();
    }

    public function revoke(Request $request, CustomerDisplayCompanion $companion)
    {
        $scope = $this->register($request);
        $request->validate(['device_id' => 'required|integer']);
        $companion->devices(...$scope)->where('id', $request->input('device_id'))->delete();

        return response()->noContent();
    }

    public function pair(Request $request, CustomerDisplayCompanion $companion)
    {
        $data = $request->validate(['code' => 'required|digits:8', 'name' => 'required|string|max:80']);
        $result = $companion->pair($data['code'], $data['name']);
        abort_unless($result, 422, 'Pairing code expired or already used. Generate a new code in the POS.');

        return response()->json($result)->header('Cache-Control', 'no-store');
    }

    private function device(Request $request, CustomerDisplayCompanion $companion): object
    {
        $device = $companion->authenticate($request->bearerToken());
        abort_unless($device, 401, 'Display is not paired.');
        // A deleted cashier or business must also invalidate the display.
        abort_unless(DB::table('users')->where('id', $device->user_id)->where('business_id', $device->business_id)->whereNull('deleted_at')->exists(), 401);

        return $device;
    }

    public function state(Request $request, CustomerDisplayCompanion $companion)
    {
        return response()->json($companion->state($this->device($request, $companion)))
            ->header('Cache-Control', 'no-store');
    }

    public function screen(Request $request, CustomerDisplayCompanion $companion)
    {
        $device = $this->device($request, $companion);
        $business = Business::findOrFail($device->business_id);
        $location = !empty($device->location_id) ? BusinessLocation::where('business_id', $device->business_id)->find($device->location_id) : null;
        $pos_layout_key = \App\Utils\PosLayout::resolve($business, $location);
        $display_preset = config('pos_layouts.'.$pos_layout_key.'.display');

        return response()->view('sale_pos.customer_display', compact('business', 'pos_layout_key', 'display_preset'))
            ->header('Cache-Control', 'no-store')
            ->header('Content-Security-Policy', "default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
    }
}
