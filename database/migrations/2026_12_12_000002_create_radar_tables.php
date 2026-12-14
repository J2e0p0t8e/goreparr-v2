<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('watch_sources', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('category', 40)->index(); // tech_event, hackathon, workshop, cyber_event, tech_news
            $table->string('driver', 40); // rss, devpost_api, ctftime, web_scrape
            $table->string('url', 500);
            $table->json('config')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('last_checked_at')->nullable();
            $table->text('last_error')->nullable();
            $table->unsignedInteger('items_found_count')->default(0);
            $table->timestamps();
        });

        Schema::create('watch_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('watch_source_id')->nullable()->constrained('watch_sources')->nullOnDelete();
            $table->string('external_hash', 64)->unique();
            $table->string('category', 40)->index();
            $table->string('title', 300);
            $table->string('url', 600);
            $table->string('location', 200)->nullable();
            $table->timestamp('published_at')->nullable()->index();
            $table->text('raw_summary')->nullable();
            $table->json('raw_payload')->nullable();
            $table->string('status', 30)->default('discovered')->index(); // discovered, approved, rejected, sent, failed
            $table->boolean('ai_used')->default(false);
            $table->json('ai_decision')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->text('whatsapp_message')->nullable();
            $table->text('send_error')->nullable();
            $table->timestamp('sent_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('radar_runs', function (Blueprint $table) {
            $table->id();
            $table->string('trigger', 30)->default('daemon');
            $table->unsignedInteger('sources_checked')->default(0);
            $table->unsignedInteger('fetched_count')->default(0);
            $table->unsignedInteger('approved_count')->default(0);
            $table->unsignedInteger('rejected_count')->default(0);
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('duration_ms')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('radar_runs');
        Schema::dropIfExists('watch_items');
        Schema::dropIfExists('watch_sources');
    }
};
