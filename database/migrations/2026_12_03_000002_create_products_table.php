<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wholesaler_id')->constrained('wholesalers')->cascadeOnDelete();
            $table->string('sku', 64)->unique();
            $table->string('name');
            $table->string('category', 50)->index();
            $table->string('brand', 100)->nullable();
            $table->string('unit', 40)->default('unité');
            $table->unsignedBigInteger('unit_price_xof');
            $table->integer('stock_qty')->default(0);
            $table->integer('min_threshold')->default(3);
            $table->text('keywords')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
