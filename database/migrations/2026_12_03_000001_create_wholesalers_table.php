<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wholesalers', function (Blueprint $table) {
            $table->id();
            $table->string('business_name');
            $table->string('sector_zone')->index();
            $table->string('gps_coords')->nullable();
            $table->string('phone_wa')->nullable();
            $table->decimal('discount_rate', 5, 4)->default(0.1500);
            $table->bigInteger('balance_due_xof')->default(0);
            $table->string('scanner_pin', 12)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wholesalers');
    }
};
