<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bot_events', function (Blueprint $table) {
            $table->string('storage_driver', 30)->nullable()->after('media_mime');
            $table->string('r2_object_key', 255)->nullable()->after('storage_driver');
        });
    }

    public function down(): void
    {
        Schema::table('bot_events', function (Blueprint $table) {
            $table->dropColumn(['storage_driver', 'r2_object_key']);
        });
    }
};
