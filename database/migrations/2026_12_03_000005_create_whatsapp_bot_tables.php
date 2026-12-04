<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_bot_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('status', 30)->default('disconnected'); // connecting, qr_ready, connected, disconnected
            $table->text('qr_code')->nullable();
            $table->string('connected_phone', 60)->nullable();
            $table->string('connected_name', 120)->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('last_heartbeat_at')->nullable();
            $table->timestamps();
        });

        Schema::create('whatsapp_auth_states', function (Blueprint $table) {
            $table->string('auth_key', 191)->primary();
            $table->longText('auth_value');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_auth_states');
        Schema::dropIfExists('whatsapp_bot_statuses');
    }
};
