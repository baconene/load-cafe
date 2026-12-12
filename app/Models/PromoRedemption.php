<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A stamp-card reward given to a customer by a cashier. */
class PromoRedemption extends Model
{
    protected $fillable = [
        'promo_event_id', 'customer_id', 'redeemed_by',
        'card_number', 'stamps_used', 'reward_description', 'redeemed_at',
        'cash_amount', 'financial_transaction_id', 'notes', 'order_id',
    ];

    protected $casts = [
        'redeemed_at' => 'datetime',
        'card_number' => 'integer',
        'stamps_used' => 'integer',
        'cash_amount' => 'decimal:2',
    ];

    public function event()
    {
        return $this->belongsTo(PromoEvent::class, 'promo_event_id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function items()
    {
        return $this->hasMany(PromoRedemptionItem::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function expense()
    {
        return $this->belongsTo(FinancialTransaction::class, 'financial_transaction_id');
    }

    /** What was given, for display: "2× Latte, 1× Croissant + ₱50 cash" */
    public function rewardSummary(): string
    {
        $parts = $this->items->map(fn ($i) => "{$i->quantity}× {$i->product_name}")->all();
        if ((float) $this->cash_amount > 0) {
            $parts[] = '₱'.number_format((float) $this->cash_amount, 2).' cash';
        }

        return $parts ? implode(', ', $parts) : ($this->reward_description ?? 'Reward');
    }

    /** Structured version for the UI. */
    public function rewardDetails(): array
    {
        return [
            'items' => $this->items->map(fn ($i) => [
                'product_id' => $i->product_id,
                'name'       => $i->product_name,
                'quantity'   => $i->quantity,
                'unit_price' => (float) $i->unit_price,
            ])->values()->all(),
            'cash'    => (float) $this->cash_amount,
            'summary' => $this->rewardSummary(),
            'notes'   => $this->notes,
            'order'   => $this->order_id && $this->order ? [
                'id'             => $this->order->id,
                'subtotal'       => (float) $this->order->subtotal,
                'discount'       => (float) $this->order->discount_amount,
                'total'          => (float) $this->order->total_amount,
                'payment_status' => $this->order->payment_status,
            ] : null,
        ];
    }

    public function cashier()
    {
        return $this->belongsTo(User::class, 'redeemed_by');
    }
}
