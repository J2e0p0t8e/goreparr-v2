<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ServiceOrder extends Model
{
    public const STATUS_LABELS = [
        'new' => 'Nouveau',
        'discussing' => 'En discussion',
        'awaiting_payment' => 'Attente paiement',
        'paid' => 'Payé',
        'in_progress' => 'En cours',
        'delivered' => 'Livré',
        'cancelled' => 'Annulé',
    ];

    protected $fillable = [
        'reference',
        'service_offer_id',
        'order_type',
        'client_name',
        'client_phone',
        'client_email',
        'chat_jid',
        'source',
        'brief',
        'preferred_slot',
        'quoted_amount_fcfa',
        'paid_amount_fcfa',
        'payment_method',
        'status',
        'owner_notes',
    ];

    protected function casts(): array
    {
        return [
            'quoted_amount_fcfa' => 'integer',
            'paid_amount_fcfa' => 'integer',
        ];
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(ServiceOffer::class, 'service_offer_id');
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ucfirst($this->status);
    }

    public static function generateReference(string $orderType = 'quote'): string
    {
        $prefix = $orderType === 'booking' ? 'RDV' : 'CMD';

        return $prefix . '-' . strtoupper(Str::random(6));
    }
}
