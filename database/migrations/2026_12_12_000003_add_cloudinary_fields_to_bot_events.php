<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bot_events', function (Blueprint $table) {
            $table->string('media_url', 600)->nullable()->after('media_path');
            $table->string('cloudinary_public_id', 255)->nullable()->after('media_mime');
            $table->string('cloudinary_resource_type', 30)->nullable()->after('cloudinary_public_id');
        });
    }

    public function down(): void
    {
        Schema::table('bot_events', function (Blueprint $table) {
            $table->dropColumn(['media_url', 'cloudinary_public_id', 'cloudinary_resource_type']);
        });
    }
};
