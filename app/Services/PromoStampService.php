<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Order;
use App\Models\PromoClaim;
use App\Models\PromoEvent;
use App\Models\PromoStamp;
use Illuminate\Database\QueryException;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turns a paid receipt into promo stamps.
 *
 * Rules:
 *  - 1 unit of an eligible order item = 1 stamp (qty 3 latte = 3 stamps)
 *  - the order must be paid and not cancelled
 *  - the order must have been placed inside the event period, and the claim must
 *    happen before the event's claim deadline (ends_at + claim_grace_days)
 *  - a receipt can be claimed ONCE per event, by one customer. This is enforced
 *    in code and by unique indexes (promo_claims: event+order,
 *    promo_stamps: event+order_item+unit_no), so concurrent scans can't double up.
 *
 * Orders are only read — nothing on the order is changed.
 */
class PromoStampService
{
    /**
     * Stamp-card events this order can count toward, with stamp count and claim state.
     *
     * @return Collection<int, array>
     */
    public function eligibilityFor(Order $order, ?Customer $customer = null, ?CarbonInterface $now = null): Collection
    {
        $now ??= now();
        $order->loadMissing('items.product');

        return PromoEvent::query()
            ->started($now)
            ->where('type', PromoEvent::TYPE_STAMP_CARD)
            ->where('starts_at', '<=', $order->created_at)
            ->where('ends_at', '>=', $order->created_at)
            ->orderBy('ends_at')
            ->get()
            ->filter(fn (PromoEvent $e) => $now->lte($e->claimDeadline()))
            ->map(function (PromoEvent $event) use ($order, $customer) {
                $claim  = PromoClaim::where('promo_event_id', $event->id)->where('order_id', $order->id)->first();
                $stamps = $this->stampUnits($event, $order)->count();

                return [
                    'event'          => $event,
                    'stamps'         => $stamps,
                    'claimed'        => (bool) $claim,
                    'claimed_by_you' => $claim && $customer && $claim->customer_id === $customer->id,
                    'claimed_at'     => $claim?->claimed_at,
                    'claimed_count'  => $claim?->stamps_count,
                ];
            })
            ->filter(fn ($row) => $row['stamps'] > 0 || $row['claimed'])
            ->values();
    }

    /**
     * Why this order can't be claimed at all, or null if it can.
     */
    public function orderBlockReason(Order $order): ?string
    {
        if ($order->status === 'cancelled') {
            return 'This order was cancelled, so it does not earn stamps.';
        }
        if (in_array($order->payment_status, ['refunded', 'voided'], true)) {
            return 'This order was refunded or voided, so it does not earn stamps.';
        }
        if ($order->payment_status !== 'paid') {
            return 'Stamps can be claimed once this order is paid.';
        }

        return null;
    }

    /**
     * Claim every open stamp-card event for this receipt.
     *
     * @return array{claimed: array<int, array>, skipped: array<int, array>, error: ?string}
     */
    public function claimAll(Customer $customer, Order $order, ?CarbonInterface $now = null): array
    {
        $now ??= now();

        if ($reason = $this->orderBlockReason($order)) {
            return ['claimed' => [], 'skipped' => [], 'error' => $reason];
        }

        $claimed = [];
        $skipped = [];

        foreach ($this->eligibilityFor($order, $customer, $now) as $row) {
            /** @var PromoEvent $event */
            $event = $row['event'];

            if ($row['claimed']) {
                $skipped[] = [
                    'event'  => $event->name,
                    'reason' => $row['claimed_by_you']
                        ? 'You already claimed this receipt.'
                        : 'This receipt was already claimed by another account.',
                ];
                continue;
            }

            $count = $this->claimOne($customer, $order, $event, $now);

            if ($count === null) {
                $skipped[] = ['event' => $event->name, 'reason' => 'This receipt was already claimed.'];
            } elseif ($count > 0) {
                $claimed[] = ['event' => $event->name, 'stamps' => $count];
            }
        }

        if (! $claimed && ! $skipped) {
            return ['claimed' => [], 'skipped' => [], 'error' => 'There are no promos this receipt can earn stamps for.'];
        }

        return ['claimed' => $claimed, 'skipped' => $skipped, 'error' => null];
    }

    /**
     * Returns the number of stamps added, or null if the receipt was already used.
     */
    public function claimOne(Customer $customer, Order $order, PromoEvent $event, ?CarbonInterface $now = null): ?int
    {
        $now ??= now();
        $units = $this->stampUnits($event, $order);

        if ($units->isEmpty()) {
            return 0;
        }

        try {
            return DB::transaction(function () use ($customer, $order, $event, $units, $now) {
                // Lock the order row so two scans of the same receipt run one after the other.
                Order::whereKey($order->id)->lockForUpdate()->first();

                if (PromoClaim::where('promo_event_id', $event->id)->where('order_id', $order->id)->exists()) {
                    return null;
                }

                $claim = PromoClaim::create([
                    'promo_event_id' => $event->id,
                    'customer_id'    => $customer->id,
                    'order_id'       => $order->id,
                    'stamps_count'   => $units->count(),
                    'claimed_at'     => $now,
                ]);

                $rows = $units->map(fn ($u) => [
                    'promo_event_id' => $event->id,
                    'promo_claim_id' => $claim->id,
                    'customer_id'    => $customer->id,
                    'order_id'       => $order->id,
                    'order_item_id'  => $u['order_item_id'],
                    'product_id'     => $u['product_id'],
                    'unit_no'        => $u['unit_no'],
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ])->all();

                PromoStamp::insert($rows);

                return $units->count();
            });
        } catch (QueryException $e) {
            // Unique index hit: someone claimed the same receipt at the same moment.
            if ($this->isUniqueViolation($e)) {
                return null;
            }
            throw $e;
        }
    }

    /**
     * The individual stamp units an order earns for an event:
     * one entry per unit of each eligible, non-cancelled item, capped per order.
     *
     * @return Collection<int, array{order_item_id:int, product_id:?int, unit_no:int}>
     */
    public function stampUnits(PromoEvent $event, Order $order): Collection
    {
        $order->loadMissing('items.product');
        $categories = $event->eligible_category_ids ? array_map('intval', $event->eligible_category_ids) : null;

        $units = collect();
        foreach ($order->items as $item) {
            if ($item->status === 'cancelled' || $item->quantity < 1) {
                continue;
            }
            if ($categories !== null && ! in_array((int) $item->product?->category_id, $categories, true)) {
                continue;
            }
            for ($n = 1; $n <= $item->quantity; $n++) {
                $units->push([
                    'order_item_id' => $item->id,
                    'product_id'    => $item->product_id,
                    'unit_no'       => $n,
                ]);
            }
        }

        if ($event->max_stamps_per_order) {
            $units = $units->take($event->max_stamps_per_order);
        }

        return $units->values();
    }

    /**
     * Stamp-card progress for a customer on one event.
     */
    public function cardProgress(PromoEvent $event, int $totalStamps): array
    {
        $required = max(1, (int) $event->stamps_required);

        return [
            'total_stamps'     => $totalStamps,
            'stamps_required'  => $required,
            'rewards_unlocked' => intdiv($totalStamps, $required),
            'current_card'     => $totalStamps % $required,
        ];
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        $code = (string) ($e->errorInfo[0] ?? $e->getCode());
        $msg  = strtolower($e->getMessage());

        return $code === '23000' || $code === '23505'
            || str_contains($msg, 'unique') || str_contains($msg, 'duplicate');
    }
}
