<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_offers', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('title', 140);
            $table->string('category', 80)->default('Bots & IA');
            $table->unsignedBigInteger('price_fcfa')->default(0);
            $table->string('price_label', 120)->nullable();
            $table->string('delivery_days', 60)->nullable();
            $table->string('tagline', 220)->nullable();
            $table->text('description')->nullable();
            $table->json('deliverables')->nullable();
            $table->string('cta_type', 30)->default('order'); // order, booking
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('service_orders', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 32)->unique();
            $table->foreignId('service_offer_id')->nullable()->constrained('service_offers')->nullOnDelete();
            $table->string('order_type', 20)->default('quote')->index(); // quote, booking
            $table->string('client_name', 120);
            $table->string('client_phone', 60)->index();
            $table->string('client_email', 160)->nullable();
            $table->string('chat_jid', 160)->nullable();
            $table->string('source', 30)->default('web'); // web, whatsapp
            $table->text('brief');
            $table->string('preferred_slot', 140)->nullable();
            $table->unsignedBigInteger('quoted_amount_fcfa')->nullable();
            $table->unsignedBigInteger('paid_amount_fcfa')->default(0);
            $table->string('payment_method', 40)->nullable();
            $table->string('status', 30)->default('new')->index(); // new, discussing, awaiting_payment, paid, in_progress, delivered, cancelled
            $table->text('owner_notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_orders');
        Schema::dropIfExists('service_offers');
    }
};
