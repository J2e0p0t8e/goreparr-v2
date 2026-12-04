<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Wholesaler extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_name',
        'sector_zone',
        'gps_coords',
        'phone_wa',
        'discount_rate',
        'balance_due_xof',
        'scanner_pin',
        'is_active',
    ];

    protected $casts = [
        'discount_rate' => 'decimal:4',
        'balance_due_xof' => 'integer',
        'is_active' => 'boolean',
    ];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
