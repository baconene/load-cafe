<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A product handed over as (part of) a stamp-card reward. */
class PromoRedemptionItem extends Model
{
    protected $fillable = ['promo_redemption_id', 'product_id', 'product_name', 'quantity', 'unit_price'];

    protected $casts = [
        'quantity'   => 'integer',
        'unit_price' => 'decimal:2',
    ];

    public function redemption()
    {
        return $this->belongsTo(PromoRedemption::class, 'promo_redemption_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
