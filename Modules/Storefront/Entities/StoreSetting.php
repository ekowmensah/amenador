<?php

namespace Modules\Storefront\Entities;

use App\Business;
use App\BusinessLocation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class StoreSetting extends Model
{
    protected $table = 'storefront_settings';
    protected $guarded = ['id'];
    protected $casts = ['enabled' => 'boolean', 'allow_cash' => 'boolean', 'enable_paystack' => 'boolean', 'delivery_enabled' => 'boolean'];

    public function business() { return $this->belongsTo(Business::class); }
    public function location() { return $this->belongsTo(BusinessLocation::class); }
    public function locations() { return $this->belongsToMany(BusinessLocation::class, 'storefront_locations', 'storefront_setting_id', 'location_id'); }
    public function availableLocations()
    {
        $query = BusinessLocation::where('business_id', $this->business_id)->where('is_active', 1);
        $ids = Schema::hasTable('storefront_locations') ? $this->locations()->pluck('business_locations.id')->all() : [];
        return $query->whereIn('id', $ids ?: [$this->location_id])->orderBy('name')->get();
    }
    public function getRouteKeyName() { return 'slug'; }

    public function deliveryAvailable(): bool
    {
        return $this->delivery_enabled && $this->delivery_fee !== null;
    }
}
