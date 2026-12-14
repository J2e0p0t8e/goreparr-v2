<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ScheduledTask extends Model
{
    protected $fillable = [
        'type',
        'target_jid',
        'schedule_label',
        'run_at',
        'payload_text',
        'media_base64',
        'media_type',
        'media_mime',
        'ptt',
        'status',
        'last_error',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'run_at' => 'datetime',
            'sent_at' => 'datetime',
            'ptt' => 'boolean',
        ];
    }
}
