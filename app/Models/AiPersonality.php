<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiPersonality extends Model
{
    protected $fillable = [
        'slug',
        'name',
        'system_prompt',
        'description',
        'examples',
        'is_active',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'examples' => 'array',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ];
    }
}
