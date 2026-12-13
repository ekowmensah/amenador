<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('storefront_locations')) { return; }
        Schema::create('storefront_locations', function (Blueprint $table) {
            $table->unsignedInteger('storefront_setting_id');
            $table->unsignedInteger('location_id');
            $table->primary(['storefront_setting_id', 'location_id']);
        });
    }

    public function down() { Schema::dropIfExists('storefront_locations'); }
};
