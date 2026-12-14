<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('stock_inquiries');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('products');
        Schema::dropIfExists('wholesalers');

        Schema::create('ai_personalities', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('name', 120);
            $table->text('system_prompt')->nullable();
            $table->longText('description')->nullable();
            $table->json('examples')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('bot_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_type', 40)->index(); // view_once, anti_delete, ai_reply, command
            $table->string('chat_jid', 140)->nullable()->index();
            $table->string('sender_phone', 80)->nullable()->index();
            $table->string('sender_name', 120)->nullable();
            $table->string('source_label', 180)->nullable();
            $table->string('media_type', 40)->nullable(); // image, video, audio, sticker, document, text
            $table->text('content')->nullable();
            $table->string('media_path', 255)->nullable();
            $table->string('media_mime', 100)->nullable();
            $table->string('ai_mode', 60)->nullable();
            $table->string('ai_provider', 60)->nullable();
            $table->text('reply_text')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('scheduled_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20)->default('message'); // message, status
            $table->string('target_jid', 140)->nullable();
            $table->string('schedule_label', 80);
            $table->timestamp('run_at')->index();
            $table->text('payload_text')->nullable();
            $table->longText('media_base64')->nullable();
            $table->string('media_type', 30)->nullable(); // image, video, audio, document
            $table->string('media_mime', 100)->nullable();
            $table->boolean('ptt')->default(false);
            $table->string('status', 20)->default('pending')->index(); // pending, sent, failed, cancelled
            $table->text('last_error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_tasks');
        Schema::dropIfExists('bot_events');
        Schema::dropIfExists('ai_personalities');
    }
};
