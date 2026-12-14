<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsappConversationMessage extends Model
{
    protected $fillable = [
        'phone_wa',
        'mode',
        'role',
        'content',
    ];
}
