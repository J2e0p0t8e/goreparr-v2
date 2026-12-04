<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_conversation_messages', function (Blueprint $table) {
            $table->id();
            $table->string('phone_wa', 60)->index();
            $table->string('role', 20); // user, assistant
            $table->text('content');
            $table->timestamps();
        });

        Schema::create('bot_settings', function (Blueprint $table) {
            $table->string('setting_key', 100)->primary();
            $table->text('setting_value')->nullable();
            $table->timestamps();
        });

        Schema::table('stock_inquiries', function (Blueprint $table) {
            $table->boolean('ai_used')->default(false)->after('response_time_ms');
        });
    }

    public function down(): void
    {
        Schema::table('stock_inquiries', function (Blueprint $table) {
            $table->dropColumn('ai_used');
        });
        Schema::dropIfExists('bot_settings');
        Schema::dropIfExists('whatsapp_conversation_messages');
    }
};
