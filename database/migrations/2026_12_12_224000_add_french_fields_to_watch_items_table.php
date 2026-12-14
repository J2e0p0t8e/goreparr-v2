<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('watch_items', function (Blueprint $table) {
            $table->string('title_fr', 320)->nullable()->after('title');
            $table->text('summary_fr')->nullable()->after('raw_summary');
        });
    }

    public function down(): void
    {
        Schema::table('watch_items', function (Blueprint $table) {
            $table->dropColumn(['title_fr', 'summary_fr']);
        });
    }
};
