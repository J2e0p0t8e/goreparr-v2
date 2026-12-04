<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsappAuthState extends Model
{
    protected $primaryKey = 'auth_key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'auth_key',
        'auth_value',
    ];
}
