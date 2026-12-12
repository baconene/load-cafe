<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $fillable = [
        'public_token',
        'claim_code',
        'user_id',
        'queue_number_id',
        'order_type',
        'status',
        'table_number',
        'customer_name',
        'customer_contact',
        'customer_address',
        'subtotal',
        'discount_amount',
        'tax_amount',
        'total_amount',
        'notes',
        'payment_status',
        'completed_at',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'completed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (Order $order) {
            if (empty($order->public_token)) {
                $order->public_token = bin2hex(random_bytes(16));
            }
            if (empty($order->claim_code)) {
                $order->claim_code = static::newClaimCode();
            }
        });
    }

    /** Uppercase letters + digits, minus look-alikes (0/O, 1/I/L) so it's easy to dictate. */
    public const CLAIM_CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /**
     * Unique 7-character stamp code, read out by the cashier when there's no
     * printed receipt; the customer types it in to claim stamps.
     */
    public static function newClaimCode(): string
    {
        $chars = self::CLAIM_CODE_ALPHABET;
        $max   = strlen($chars) - 1;

        do {
            $code = '';
            for ($i = 0; $i < 7; $i++) {
                $code .= $chars[random_int(0, $max)];
            }
        } while (static::where('claim_code', $code)->exists());

        return $code;
    }

    /** What a customer typed → stored form: uppercase, no spaces or dashes. */
    public static function normaliseClaimCode(string $input): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $input));
    }

    /** "ABC DEFG" — easier to read out loud. */
    public function formattedClaimCode(): ?string
    {
        return $this->claim_code ? substr($this->claim_code, 0, 3).' '.substr($this->claim_code, 3) : null;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function queueNumber()
    {
        return $this->belongsTo(QueueNumber::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function calculateTotals()
    {
        $subtotal = $this->items()->sum('subtotal');
        $totalAmount = $subtotal - ($this->discount_amount ?? 0);

        $this->update([
            'subtotal' => $subtotal,
            'tax_amount' => 0,
            'total_amount' => max(0, $totalAmount),
        ]);

        return $this;
    }
}
