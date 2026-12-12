<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Carbon\CarbonInterface;

class PromoEvent extends Model
{
    public const TYPE_STAMP_CARD = 'stamp_card';
    public const TYPE_DISCOUNT   = 'discount';
    public const TYPE_EVENT      = 'event';

    public const TYPES = [self::TYPE_STAMP_CARD, self::TYPE_DISCOUNT, self::TYPE_EVENT];

    protected $fillable = [
        'name', 'slug', 'type', 'description', 'terms',
        'starts_at', 'ends_at', 'claim_grace_days',
        'stamps_required', 'reward_description', 'eligible_category_ids', 'max_stamps_per_order',
        'reward_product_ids', 'reward_cash_amount', 'reward_discount_percent', 'reward_discount_cap',
        'accent_color', 'stamp_icon_path', 'is_active',
    ];

    protected $casts = [
        'starts_at'             => 'datetime',
        'ends_at'               => 'datetime',
        'eligible_category_ids' => 'array',
        'reward_product_ids'    => 'array',
        'reward_cash_amount'    => 'decimal:2',
        'reward_discount_percent' => 'integer',
        'reward_discount_cap'   => 'decimal:2',
        'is_active'             => 'boolean',
        'claim_grace_days'      => 'integer',
        'stamps_required'       => 'integer',
        'max_stamps_per_order'  => 'integer',
    ];

    public function claims()
    {
        return $this->hasMany(PromoClaim::class);
    }

    public function stamps()
    {
        return $this->hasMany(PromoStamp::class);
    }

    public function redemptions()
    {
        return $this->hasMany(PromoRedemption::class);
    }

    /** Default reward products (for pre-filling the cashier's reward picker). */
    public function rewardProducts(): array
    {
        $ids = array_map('intval', $this->reward_product_ids ?? []);
        if (! $ids) {
            return [];
        }

        return Product::whereIn('id', $ids)->get(['id', 'name', 'price'])
            ->sortBy(fn ($p) => array_search($p->id, $ids, true))
            ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'price' => (float) $p->price])
            ->values()->all();
    }

    /**
     * Discount the promo gives on a reward order: discount % of the order
     * (100 = free), limited by the optional peso cap.
     */
    public function rewardDiscountFor(float $subtotal): float
    {
        $pct      = max(0, min(100, (int) ($this->reward_discount_percent ?? 100)));
        $discount = round($subtotal * $pct / 100, 2);
        if ($this->reward_discount_cap !== null) {
            $discount = min($discount, (float) $this->reward_discount_cap);
        }

        return max(0, min($subtotal, $discount));
    }

    public function isStampCard(): bool
    {
        return $this->type === self::TYPE_STAMP_CARD;
    }

    /** Last moment a receipt can still be claimed for this event. */
    public function claimDeadline(): CarbonInterface
    {
        return $this->ends_at->copy()->addDays($this->claim_grace_days);
    }

    /** Active events that have started (may still be filtered by claim window in PHP). */
    public function scopeStarted(Builder $q, ?CarbonInterface $now = null): Builder
    {
        return $q->where('is_active', true)->where('starts_at', '<=', $now ?? now());
    }

    /** True while the event is running or still inside its claim grace window. */
    public function isClaimOpen(?CarbonInterface $now = null): bool
    {
        return in_array($this->status($now), ['running', 'claim_window'], true);
    }

    public function status(?CarbonInterface $now = null): string
    {
        $now ??= now();

        if (! $this->is_active) return 'inactive';
        if ($now->lt($this->starts_at)) return 'upcoming';
        if ($now->lte($this->ends_at)) return 'running';
        if ($now->lte($this->claimDeadline())) return 'claim_window';

        return 'ended';
    }

    /** Public URL of the uploaded stamp image, or null for the default cup. */
    public function stampIconUrl(): ?string
    {
        return $this->stamp_icon_path ? '/storage/'.$this->stamp_icon_path : null;
    }
}
