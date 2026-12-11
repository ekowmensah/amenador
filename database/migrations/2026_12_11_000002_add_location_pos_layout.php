<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up() {
        Schema::table('business_locations', function (Blueprint $table) { $table->string('pos_layout', 32)->nullable(); });
        Schema::table('customer_display_devices', function (Blueprint $table) { $table->unsignedInteger('location_id')->nullable(); });
    }
    public function down() {
        Schema::table('customer_display_devices', function (Blueprint $table) { $table->dropColumn('location_id'); });
        Schema::table('business_locations', function (Blueprint $table) { $table->dropColumn('pos_layout'); });
    }
};
