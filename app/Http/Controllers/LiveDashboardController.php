<?php

namespace App\Http\Controllers;

use App\BusinessLocation;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LiveDashboardController extends Controller
{
    private function locations(Request $request)
    {
        abort_unless($request->user()->can('live_dashboard.view'), 403);
        $businessId = (int) $request->session()->get('user.business_id');
        abort_unless($businessId && $businessId === (int) $request->user()->business_id, 403);
        $permitted = $request->user()->permitted_locations();

        return BusinessLocation::where('business_id', $businessId)
            ->when($permitted !== 'all', function ($query) use ($permitted) {
                $query->whereIn('id', $permitted);
            })->orderBy('name')->get(['id', 'name']);
    }

    public function index(Request $request)
    {
        return view('live_dashboard.index', ['locations' => $this->locations($request)]);
    }

    public function data(Request $request)
    {
        $locations = $this->locations($request);
        $input = $request->validate([
            'start' => 'required|date_format:Y-m-d',
            'end' => 'required|date_format:Y-m-d|after_or_equal:start',
            'location_id' => 'nullable|integer',
        ]);
        $start = Carbon::createFromFormat('!Y-m-d', $input['start']);
        $end = Carbon::createFromFormat('!Y-m-d', $input['end']);
        abort_if($start->diffInDays($end) > 365, 422, 'Choose a date range of at most 366 days.');

        $locationIds = $locations->pluck('id')->map(function ($id) { return (int) $id; })->all();
        if (! empty($input['location_id'])) {
            abort_unless(in_array((int) $input['location_id'], $locationIds, true), 403);
            $locationIds = [(int) $input['location_id']];
        }
        $businessId = (int) $request->session()->get('user.business_id');
        $query = DB::table('transactions as t')->where('t.business_id', $businessId)
            ->whereIn('t.location_id', $locationIds)
            ->where('t.transaction_date', '>=', $start->format('Y-m-d').' 00:00:00')
            ->where('t.transaction_date', '<', $end->copy()->addDay()->format('Y-m-d').' 00:00:00')
            ->where(function ($q) {
                $q->where(function ($sales) { $sales->where('t.type', 'sell')->where('t.status', 'final')->where('t.is_suspend', 0); })
                    ->orWhereIn('t.type', ['purchase', 'expense']);
            });
        $hourly = $start->equalTo($end);
        $driver = DB::connection()->getDriverName();
        $bucket = $hourly ? ($driver === 'sqlite' ? "strftime('%Y-%m-%d %H:00', t.transaction_date)" : "DATE_FORMAT(t.transaction_date, '%Y-%m-%d %H:00')") : 'DATE(t.transaction_date)';
        $grouped = (clone $query)->selectRaw("$bucket as bucket, t.type, COUNT(*) as count, COALESCE(SUM(t.final_total), 0) as amount")
            ->groupBy('bucket', 't.type')->get();
        $series = [];
        $totals = ['sell' => 0, 'purchase' => 0, 'expense' => 0, 'sales_count' => 0];
        if ($hourly) {
            for ($hour = 0; $hour < 24; $hour++) {
                $key = $start->copy()->addHours($hour)->format('Y-m-d H:00');
                $series[$key] = ['label' => sprintf('%02d:00', $hour), 'sell' => 0, 'purchase' => 0, 'expense' => 0];
            }
        } else {
            for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
                $key = $day->format('Y-m-d');
                $series[$key] = ['label' => $key, 'sell' => 0, 'purchase' => 0, 'expense' => 0];
            }
        }
        foreach ($grouped as $row) {
            if (isset($series[$row->bucket])) $series[$row->bucket][$row->type] = (float) $row->amount;
            $totals[$row->type] += (float) $row->amount;
            if ($row->type === 'sell') $totals['sales_count'] += (int) $row->count;
        }

        // Count transactions with stock-tracked lines; summing unlike product units is misleading.
        $movement = DB::table('transactions as t')->where('t.business_id', $businessId)
            ->whereIn('t.location_id', $locationIds)
            ->where('t.transaction_date', '>=', $start->format('Y-m-d').' 00:00:00')
            ->where('t.transaction_date', '<', $end->copy()->addDay()->format('Y-m-d').' 00:00:00')
            ->where(function ($q) {
                foreach ([['sell', 'final', 'transaction_sell_lines'], ['purchase', 'received', 'purchase_lines'], ['stock_adjustment', null, 'stock_adjustment_lines']] as $definition) {
                    $q->orWhere(function ($type) use ($definition) {
                        $type->where('t.type', $definition[0]);
                        if ($definition[1] !== null) $type->where('t.status', $definition[1]);
                        if ($definition[0] === 'sell') $type->where('t.is_suspend', 0);
                        $type->whereExists(function ($lines) use ($definition) {
                            $lines->selectRaw('1')->from($definition[2].' as line')
                                ->join('products as product', 'product.id', '=', 'line.product_id')
                                ->whereColumn('line.transaction_id', 't.id')
                                ->whereColumn('product.business_id', 't.business_id')->where('product.enable_stock', 1);
                        });
                    });
                }
            })->selectRaw("$bucket as bucket, t.type, COUNT(*) as count")->groupBy('bucket', 't.type')->get();
        $stockSeries = [];
        foreach ($series as $key => $row) $stockSeries[$key] = ['label' => $row['label'], 'sell' => 0, 'purchase' => 0, 'stock_adjustment' => 0];
        foreach ($movement as $row) if (isset($stockSeries[$row->bucket])) $stockSeries[$row->bucket][$row->type] = (int) $row->count;

        // Stock is a current snapshot, grouped per product and location, not a sum of unlike units.
        $stockByLocation = DB::table('variation_location_details as vld')->join('variations as v', 'v.id', '=', 'vld.variation_id')
            ->whereNull('v.deleted_at')->whereIn('vld.location_id', $locationIds)
            ->select('vld.product_id', 'vld.location_id')->selectRaw('SUM(vld.qty_available) as quantity')
            ->groupBy('vld.product_id', 'vld.location_id');
        $productLocations = DB::table('product_locations')->select('product_id', 'location_id')->distinct();
        $stock = DB::query()->fromSub($productLocations, 'pl')->join('products as p', 'p.id', '=', 'pl.product_id')
            ->join('business_locations as l', 'l.id', '=', 'pl.location_id')
            ->leftJoinSub($stockByLocation, 's', function ($join) {
                $join->on('s.product_id', '=', 'pl.product_id')->on('s.location_id', '=', 'pl.location_id');
            })->where('p.business_id', $businessId)->where('l.business_id', $businessId)
            ->whereIn('pl.location_id', $locationIds)->where('p.enable_stock', 1)->where('p.is_inactive', 0);
        $stockCounts = (clone $stock)->selectRaw('COUNT(*) as tracked, SUM(CASE WHEN COALESCE(s.quantity, 0) <= 0 THEN 1 ELSE 0 END) as out_of_stock, SUM(CASE WHEN COALESCE(s.quantity, 0) > 0 AND p.alert_quantity IS NOT NULL AND s.quantity <= p.alert_quantity THEN 1 ELSE 0 END) as low_stock')->first();
        $tracked = (int) ($stockCounts->tracked ?? 0);
        $out = (int) ($stockCounts->out_of_stock ?? 0);
        $low = (int) ($stockCounts->low_stock ?? 0);
        $alerts = (clone $stock)->where(function ($q) {
            $q->whereRaw('COALESCE(s.quantity, 0) <= 0')->orWhereRaw('(p.alert_quantity IS NOT NULL AND s.quantity <= p.alert_quantity)');
        })->select('p.name', 'p.sku', 'l.name as location')->selectRaw('COALESCE(s.quantity, 0) as quantity')
            ->orderBy('quantity')->orderBy('p.name')->limit(8)->get();

        $recent = (clone $query)->leftJoin('business_locations as l', 'l.id', '=', 't.location_id')
            ->select('t.type', 't.invoice_no', 't.ref_no', 't.final_total', 't.transaction_date', 'l.name as location')
            ->orderByDesc('t.created_at')->orderByDesc('t.id')->limit(8)->get();

        return response()->json([
            'totals' => $totals, 'series' => array_values($series), 'stock_series' => array_values($stockSeries), 'hourly' => $hourly,
            'stock' => ['tracked' => $tracked, 'healthy' => max(0, $tracked - $out - $low), 'low' => $low, 'out' => $out, 'alerts' => $alerts],
            'recent' => $recent, 'updated_at' => now()->toIso8601String(),
        ])->header('Cache-Control', 'no-store');
    }
}
