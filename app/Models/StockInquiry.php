<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockInquiry extends Model
{
    protected $fillable = [
        'phone_wa',
        'sender_name',
        'query_text',
        'detected_zone',
        'matched_count',
        'matched_product_ids',
        'reply_text',
        'response_time_ms',
        'ai_used',
    ];

    protected $casts = [
        'matched_count' => 'integer',
        'matched_product_ids' => 'array',
        'response_time_ms' => 'integer',
        'ai_used' => 'boolean',
    ];
}
