<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    protected $fillable = [
        'product_id',
        'type',
        'quantity',
        'previous_qty',
        'new_qty',
        'reason',
        'actor_phone',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'previous_qty' => 'integer',
        'new_qty' => 'integer',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
