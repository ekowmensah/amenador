<?php
namespace Modules\Pharmacy\Http\Controllers;

class DataController
{
    private function active(): bool
    {
        $module = \Module::find('Pharmacy');
        return $module && $module->isEnabled();
    }
    public function user_permissions()
    {
        if (!$this->active()) return [];
        return [
            ['value' => 'pharmacy.view', 'label' => 'View dispensing records and prescriptions', 'default' => false],
            ['value' => 'pharmacy.dispense', 'label' => 'Enter and edit dispensing directions', 'default' => false],
            ['value' => 'pharmacy.confirm', 'label' => 'Confirm directions and print dispensing labels', 'default' => false],
            ['value' => 'pharmacy.attach', 'label' => 'Upload prescriptions', 'default' => false],
            ['value' => 'pharmacy.products', 'label' => 'Manage pharmacy product information', 'default' => false],
        ];
    }
    public function modifyAdminMenu()
    {
        if ($this->active() && auth()->check() && auth()->user()->can('pharmacy.view')) {
            \Menu::modify('admin-sidebar-menu', function ($menu) {
                $menu->url(route('pharmacy.index'), 'Pharmacy', ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M8 3h8v4H8zM7 7h10v13H7zM10 13h4m-2-2v4"/></svg>', 'active' => request()->segment(1) === 'pharmacy'])->order(88);
            });
        }
    }
    public function get_pos_screen_view($arguments)
    {
        if (!$this->active() || !auth()->check() || !auth()->user()->can('pharmacy.view')) return [];
        $prefill = [];
        $saleId = request()->route('po') ?: request()->route('pos');
        if ($saleId && auth()->user()->can('pharmacy.dispense')) {
            $business = (int) session('user.business_id');
            if (!$business || $business !== (int) auth()->user()->business_id) return [];
            $locations = auth()->user()->permitted_locations();
            $sale = \App\Transaction::where('business_id', $business)->where('type', 'sell')
                ->when($locations !== 'all', fn ($q) => $q->whereIn('location_id', $locations))->find($saleId);
            if ($sale) {
                $record = \DB::table('pharmacy_records')->where('business_id', $business)->where('transaction_id', $sale->id)->first();
                if ($record) $prefill = \DB::table('pharmacy_directions')->where('record_id', $record->id)->pluck('patient_instruction', 'sell_line_id')->all();
            }
        }
        return ['module_js_path' => 'pharmacy::pos-link', 'view_data' => ['directions' => $prefill, 'can_dispense' => auth()->user()->can('pharmacy.dispense')]];
    }
    public function after_sale_saved($arguments)
    {
        if (!$this->active()) return;
        app(\Modules\Pharmacy\Services\PosDirections::class)->save($arguments['transaction'], $arguments['input']);
    }
}
