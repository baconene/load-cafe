<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One receipt (order) claimed by one customer for one promo event. */
class PromoClaim extends Model
{
    protected $fillable = ['promo_event_id', 'customer_id', 'order_id', 'stamps_count', 'claimed_at'];

    protected $casts = [
        'claimed_at'   => 'datetime',
        'stamps_count' => 'integer',
    ];

    public function event()
    {
        return $this->belongsTo(PromoEvent::class, 'promo_event_id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function stamps()
    {
        return $this->hasMany(PromoStamp::class);
    }
}
