<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsappChatMessage extends Model
{
    protected $fillable = [
        'chat_jid',
        'chat_name',
        'sender_phone',
        'sender_name',
        'is_group',
        'direction',
        'message_type',
        'is_view_once',
        'body',
        'media_url',
        'media_path',
        'media_mime',
        'cloudinary_public_id',
        'cloudinary_resource_type',
        'wa_message_id',
        'is_read',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'is_group' => 'boolean',
            'is_view_once' => 'boolean',
            'is_read' => 'boolean',
            'sent_at' => 'datetime',
        ];
    }

    public function displayLabel(): string
    {
        $name = trim((string) $this->chat_name);
        if ($name !== '') {
            return $name;
        }

        if ($this->sender_name && !$this->is_group) {
            return (string) $this->sender_name;
        }

        return explode('@', (string) $this->chat_jid)[0];
    }
}
