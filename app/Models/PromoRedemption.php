<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A stamp-card reward given to a customer by a cashier. */
class PromoRedemption extends Model
{
    protected $fillable = [
        'promo_event_id', 'customer_id', 'redeemed_by',
        'card_number', 'stamps_used', 'reward_description', 'redeemed_at',
    ];

    protected $casts = [
        'redeemed_at' => 'datetime',
        'card_number' => 'integer',
        'stamps_used' => 'integer',
    ];

    public function event()
    {
        return $this->belongsTo(PromoEvent::class, 'promo_event_id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function cashier()
    {
        return $this->belongsTo(User::class, 'redeemed_by');
    }
}
