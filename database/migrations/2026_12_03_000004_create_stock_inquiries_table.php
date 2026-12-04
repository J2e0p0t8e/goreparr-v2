<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_inquiries', function (Blueprint $table) {
            $table->id();
            $table->string('phone_wa', 60)->index();
            $table->string('sender_name', 120)->nullable();
            $table->text('query_text');
            $table->string('detected_zone', 80)->nullable();
            $table->unsignedInteger('matched_count')->default(0);
            $table->json('matched_product_ids')->nullable();
            $table->text('reply_text');
            $table->unsignedInteger('response_time_ms')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_inquiries');
    }
};
