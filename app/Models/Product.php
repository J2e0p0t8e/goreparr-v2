<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'wholesaler_id',
        'sku',
        'name',
        'category',
        'brand',
        'unit',
        'unit_price_xof',
        'stock_qty',
        'min_threshold',
        'keywords',
        'description',
        'is_active',
    ];

    protected $casts = [
        'unit_price_xof' => 'integer',
        'stock_qty' => 'integer',
        'min_threshold' => 'integer',
        'is_active' => 'boolean',
    ];

    public function wholesaler(): BelongsTo
    {
        return $this->belongsTo(Wholesaler::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function isAvailable(): bool
    {
        return $this->is_active && $this->stock_qty > 0;
    }

    public function isLowStock(): bool
    {
        return $this->stock_qty > 0 && $this->stock_qty <= $this->min_threshold;
    }

    public function categoryLabel(): string
    {
        return config("goreparr.categories.{$this->category}", ucfirst($this->category));
    }

    public function formattedPrice(): string
    {
        return number_format($this->unit_price_xof, 0, ',', ' ') . ' FCFA';
    }
}
