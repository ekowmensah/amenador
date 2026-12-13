<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up()
    {
        if (!Schema::hasTable('pharmacy_records')) Schema::create('pharmacy_records', function (Blueprint $t) {
            $t->bigIncrements('id'); $t->unsignedBigInteger('business_id')->index(); $t->unsignedBigInteger('location_id')->index();
            $t->unsignedBigInteger('transaction_id'); $t->string('patient_name', 191)->nullable(); $t->string('prescriber', 191)->nullable();
            $t->date('prescription_date')->nullable(); $t->unsignedBigInteger('created_by'); $t->timestamps();
            $t->unique(['business_id', 'transaction_id']);
        });
        if (!Schema::hasTable('pharmacy_directions')) Schema::create('pharmacy_directions', function (Blueprint $t) {
            $t->bigIncrements('id'); $t->unsignedBigInteger('record_id')->index(); $t->unsignedBigInteger('sell_line_id');
            $t->string('dose', 80)->nullable(); $t->string('route', 80)->nullable(); $t->string('frequency', 191)->nullable();
            $t->string('duration', 80)->nullable(); $t->text('patient_instruction')->nullable();
            $t->unsignedBigInteger('updated_by'); $t->unsignedBigInteger('confirmed_by')->nullable(); $t->timestamp('confirmed_at')->nullable(); $t->string('confirmation_hash', 64)->nullable();
            $t->timestamps(); $t->unique(['record_id', 'sell_line_id']);
        });
        if (!Schema::hasTable('pharmacy_direction_history')) Schema::create('pharmacy_direction_history', function (Blueprint $t) {
            $t->bigIncrements('id'); $t->unsignedBigInteger('record_id')->index(); $t->unsignedBigInteger('sell_line_id');
            $t->longText('snapshot'); $t->unsignedBigInteger('actor_id'); $t->string('action', 20); $t->timestamp('created_at');
        });
        if (!Schema::hasTable('pharmacy_attachments')) Schema::create('pharmacy_attachments', function (Blueprint $t) {
            $t->bigIncrements('id'); $t->unsignedBigInteger('record_id')->index(); $t->string('path'); $t->string('original_name', 191);
            $t->string('mime', 100); $t->unsignedBigInteger('uploaded_by'); $t->timestamps();
        });
        if (!Schema::hasTable('pharmacy_products')) Schema::create('pharmacy_products', function (Blueprint $t) {
            $t->bigIncrements('id'); $t->unsignedBigInteger('business_id'); $t->unsignedBigInteger('product_id');
            $t->boolean('is_medicine')->default(true); $t->boolean('prescription_required')->default(false);
            $t->string('strength', 100)->nullable(); $t->string('dosage_form', 100)->nullable(); $t->timestamps();
            $t->unique(['business_id', 'product_id']);
        });
    }
    public function down() { /* Prescription records are retained when disabling the module. */ }
};
