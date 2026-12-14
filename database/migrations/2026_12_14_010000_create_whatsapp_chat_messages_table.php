<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_chat_messages', function (Blueprint $table) {
            $table->id();
            $table->string('chat_jid', 160)->index();
            $table->string('chat_name', 160)->nullable();
            $table->string('sender_phone', 80)->nullable()->index();
            $table->string('sender_name', 120)->nullable();
            $table->boolean('is_group')->default(false)->index();
            $table->string('direction', 10)->default('in')->index();
            $table->string('message_type', 30)->default('text');
            $table->boolean('is_view_once')->default(false)->index();
            $table->text('body')->nullable();
            $table->string('media_url', 600)->nullable();
            $table->string('media_path', 255)->nullable();
            $table->string('media_mime', 100)->nullable();
            $table->string('cloudinary_public_id', 255)->nullable();
            $table->string('cloudinary_resource_type', 30)->nullable();
            $table->string('wa_message_id', 140)->nullable()->index();
            $table->boolean('is_read')->default(false)->index();
            $table->timestamp('sent_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_chat_messages');
    }
};
