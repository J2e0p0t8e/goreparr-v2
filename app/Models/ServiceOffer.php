<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceOffer extends Model
{
    protected $fillable = [
        'slug',
        'title',
        'category',
        'price_fcfa',
        'price_label',
        'delivery_days',
        'tagline',
        'description',
        'deliverables',
        'cta_type',
        'is_featured',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'price_fcfa' => 'integer',
            'deliverables' => 'array',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(ServiceOrder::class);
    }

    public function formattedPrice(): string
    {
        $label = trim((string) $this->price_label);
        if ($label !== '') {
            return $label;
        }

        if ($this->price_fcfa <= 0) {
            return 'Sur devis';
        }

        return number_format($this->price_fcfa, 0, ',', ' ') . ' FCFA';
    }
}
