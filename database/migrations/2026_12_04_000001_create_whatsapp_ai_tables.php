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
            $table->string('phone_wa', 120)->index();
            $table->string('mode', 60)->default('default');
            $table->string('role', 20); // user, assistant
            $table->text('content');
            $table->timestamps();
        });

        Schema::create('bot_settings', function (Blueprint $table) {
            $table->string('setting_key', 100)->primary();
            $table->longText('setting_value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_settings');
        Schema::dropIfExists('whatsapp_conversation_messages');
    }
};
