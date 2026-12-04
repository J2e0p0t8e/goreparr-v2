<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsappBotStatus extends Model
{
    protected $fillable = [
        'status',
        'qr_code',
        'connected_phone',
        'connected_name',
        'last_error',
        'last_heartbeat_at',
    ];

    protected $casts = [
        'last_heartbeat_at' => 'datetime',
    ];

    public static function current(): self
    {
        return static::firstOrCreate([], [
            'status' => 'disconnected',
        ]);
    }
}
