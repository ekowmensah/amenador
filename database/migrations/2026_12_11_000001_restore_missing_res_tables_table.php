<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('res_tables')) {
            Schema::create('res_tables', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('business_id')->unsigned();
                $table->foreign('business_id')->references('id')->on('business')->onDelete('cascade');
                $table->integer('location_id')->unsigned();
                $table->string('name');
                $table->text('description')->nullable();
                $table->integer('created_by')->unsigned();
                $table->softDeletes();
                $table->timestamps();
            });
        }
    }

    public function down()
    {
        // The original migration owns this table and its data.
    }
};
