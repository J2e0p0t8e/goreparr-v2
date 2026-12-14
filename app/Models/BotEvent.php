<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BotEvent extends Model
{
    protected $fillable = [
        'event_type',
        'chat_jid',
        'sender_phone',
        'sender_name',
        'source_label',
        'media_type',
        'content',
        'media_path',
        'media_url',
        'media_mime',
        'cloudinary_public_id',
        'cloudinary_resource_type',
        'ai_mode',
        'ai_provider',
        'reply_text',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }
}
