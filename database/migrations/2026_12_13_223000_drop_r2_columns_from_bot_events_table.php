<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bot_events', function (Blueprint $table) {
            $cols = array_filter(['storage_driver', 'r2_object_key'], fn ($c) => Schema::hasColumn('bot_events', $c));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        if (Schema::hasTable('bot_settings')) {
            DB::table('bot_settings')
                ->where('setting_key', 'like', 'r2_%')
                ->delete();
        }
    }

    public function down(): void
    {
        // Switched back to Cloudinary per user clarification.
    }
};
