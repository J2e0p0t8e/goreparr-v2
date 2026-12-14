<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('watch_items', function (Blueprint $table) {
            $table->string('attendance_mode', 20)->nullable()->index()->after('location');
        });
    }

    public function down(): void
    {
        Schema::table('watch_items', function (Blueprint $table) {
            $table->dropIndex(['attendance_mode']);
            $table->dropColumn('attendance_mode');
        });
    }
};
