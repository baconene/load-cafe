<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One stamp = one unit of one order item, used once per promo event. */
class PromoStamp extends Model
{
    protected $fillable = [
        'promo_event_id', 'promo_claim_id', 'customer_id',
        'order_id', 'order_item_id', 'product_id', 'unit_no',
    ];

    public function event()
    {
        return $this->belongsTo(PromoEvent::class, 'promo_event_id');
    }

    public function claim()
    {
        return $this->belongsTo(PromoClaim::class, 'promo_claim_id');
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function orderItem()
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
