<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('watch_items');
        Schema::dropIfExists('watch_sources');
        Schema::dropIfExists('radar_runs');

        if (Schema::hasTable('bot_settings')) {
            DB::table('bot_settings')
                ->whereIn('setting_key', ['radar_enabled', 'radar_target_phones'])
                ->delete();
        }
    }

    public function down(): void
    {
        // Feature removed permanently by user request.
    }
};
