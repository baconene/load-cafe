<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Order;
use App\Models\PromoClaim;
use App\Models\PromoEvent;
use App\Models\FinancialTransaction;
use App\Models\PaymentTender;
use App\Models\Product;
use App\Models\PromoRedemption;
use App\Models\PromoStamp;
use App\Models\User;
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
    public function __construct(private OrderService $orders) {}

    /**
     * Stamp-card events this order can count toward, with stamp count and claim state.
     *
     * @return Collection<int, array>
     */
    public function eligibilityFor(Order $order, ?Customer $customer = null, ?CarbonInterface $now = null): Collection
    {
        $now ??= now();
        $order->loadMissing('items.product');

        // An order created as a promo reward doesn't earn stamps itself.
        if ($this->isRewardOrder($order)) {
            return collect();
        }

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
     * Stamp-card promos running right now (orders placed now earn stamps).
     * Used by the POS to show the order's stamp code.
     *
     * @return Collection<int, PromoEvent>
     */
    public function runningStampPromos(?CarbonInterface $now = null): Collection
    {
        $now ??= now();

        return PromoEvent::where('is_active', true)
            ->where('type', PromoEvent::TYPE_STAMP_CARD)
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>=', $now)
            ->orderBy('ends_at')
            ->get();
    }

    /**
     * Why this order can't be claimed at all, or null if it can.
     */
    public function orderBlockReason(Order $order): ?string
    {
        if ($this->isRewardOrder($order)) {
            return 'This order is a promo reward, so it does not earn stamps.';
        }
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
     *
     * Every `stamps_required` stamps completes a card (= 1 reward). Rewards are
     * "available" until a cashier marks them claimed (promo_redemptions).
     */
    public function cardProgress(PromoEvent $event, int $totalStamps, int $redeemed = 0): array
    {
        $required  = max(1, (int) $event->stamps_required);
        $unlocked  = intdiv($totalStamps, $required);
        $available = max(0, $unlocked - $redeemed);

        return [
            'total_stamps'      => $totalStamps,
            'stamps_required'   => $required,
            'rewards_unlocked'  => $unlocked,
            'rewards_redeemed'  => $redeemed,
            'rewards_available' => $available,
            // Stamps on the card shown now (a full card stays full until claimed)
            'current_card'      => $available > 0 ? $required : $totalStamps % $required,
            'next_card_stamps'  => $totalStamps % $required,
            // Card numbers: stamps beyond a full card start the next card.
            // card_number = the card on screen (the full one waiting, or the one being filled)
            'card_number'       => $available > 0 ? $redeemed + 1 : $unlocked + 1,
            // The card whose reward can be approved next (null if none is complete)
            'claimable_card'    => $available > 0 ? $redeemed + 1 : null,
        ];
    }

    /** Progress for one customer, read fresh from the database. */
    public function customerProgress(PromoEvent $event, Customer $customer): array
    {
        return $this->cardProgress(
            $event,
            PromoStamp::where('promo_event_id', $event->id)->where('customer_id', $customer->id)->count(),
            PromoRedemption::where('promo_event_id', $event->id)->where('customer_id', $customer->id)->count(),
        );
    }

    /**
     * Cashier marks one completed card as claimed.
     *
     * @return array{ok: bool, message: string, redemption: ?PromoRedemption}
     */
    /**
     * @param  array{items?: array<int, array{product_id:int, quantity:int}>, cash?: float|int|string|null, notes?: ?string, order_type?: ?string}  $reward
     *         What was handed over: products (name/price saved as they are now) and/or cash.
     *         Products become a real order (inventory, queue, kitchen) discounted by the
     *         promo's settings (discount %, optional cap). Cash is logged as an expense
     *         (Cash tender) so it comes out of the drawer count.
     */
    public function redeem(PromoEvent $event, Customer $customer, ?User $cashier, ?CarbonInterface $now = null, ?int $cardNumber = null, array $reward = []): array
    {
        $now ??= now();

        if (! $event->isStampCard()) {
            return ['ok' => false, 'message' => 'This promo has no stamp-card reward.', 'redemption' => null];
        }

        try {
            return DB::transaction(function () use ($event, $customer, $cashier, $now, $cardNumber, $reward) {
                // Serialise redemptions for this customer so a double tap can't give two rewards.
                Customer::whereKey($customer->id)->lockForUpdate()->first();

                $progress = $this->customerProgress($event, $customer);

                // A QR belongs to one card: once that card's reward is given, it's done.
                if ($cardNumber !== null) {
                    if ($cardNumber <= $progress['rewards_redeemed']) {
                        return ['ok' => false, 'message' => "Card #{$cardNumber}'s reward was already claimed. This QR can't be used again.", 'redemption' => null];
                    }
                    if ($cardNumber !== $progress['claimable_card']) {
                        return ['ok' => false, 'message' => "Card #{$cardNumber} isn't complete yet.", 'redemption' => null];
                    }
                }

                if ($progress['rewards_available'] < 1) {
                    return ['ok' => false, 'message' => 'No reward available — this card is not complete yet or was already claimed.', 'redemption' => null];
                }

                $cash       = round(max(0, (float) ($reward['cash'] ?? 0)), 2);
                $cardNo     = $progress['rewards_redeemed'] + 1;
                $redemption = PromoRedemption::create([
                    'promo_event_id'     => $event->id,
                    'customer_id'        => $customer->id,
                    'redeemed_by'        => $cashier?->id,
                    'card_number'        => $cardNo,
                    'stamps_used'        => $progress['stamps_required'],
                    'reward_description' => $event->reward_description,
                    'redeemed_at'        => $now,
                    'cash_amount'        => $cash,
                    'notes'              => $reward['notes'] ?? null,
                ]);

                // Products given (same product listed twice is merged)
                $qty = [];
                foreach ($reward['items'] ?? [] as $line) {
                    $id = (int) ($line['product_id'] ?? 0);
                    $n  = (int) ($line['quantity'] ?? 0);
                    if ($id > 0 && $n > 0) {
                        $qty[$id] = ($qty[$id] ?? 0) + $n;
                    }
                }
                if ($qty) {
                    $products = Product::whereIn('id', array_keys($qty))->get(['id', 'name', 'price'])->keyBy('id');
                    foreach ($qty as $id => $n) {
                        if ($product = $products->get($id)) {
                            $redemption->items()->create([
                                'product_id'   => $product->id,
                                'product_name' => $product->name,
                                'quantity'     => $n,
                                'unit_price'   => $product->price ?? 0,
                            ]);
                        }
                    }

                    // The products go through as a real order, discounted by the promo.
                    $order = $this->createRewardOrder($event, $customer, $cardNo, $redemption, $qty, $products, $reward['order_type'] ?? 'dine_in');
                    $redemption->update(['order_id' => $order->id]);
                }

                // Cash reward → expense, paid from the cash drawer
                if ($cash > 0) {
                    $expense = FinancialTransaction::create([
                        'type'              => 'expense',
                        'amount'            => $cash,
                        'description'       => "Promo cash reward — {$event->name} card #{$cardNo} ({$customer->name})",
                        'notes'             => 'Stamp-card reward'.(! empty($reward['notes']) ? ': '.$reward['notes'] : ''),
                        'payment_tender_id' => PaymentTender::where('name', 'Cash')->value('id'),
                        'user_id'           => $cashier?->id,
                        'transacted_at'     => $now,
                    ]);
                    $redemption->update(['financial_transaction_id' => $expense->id]);
                }

                return ['ok' => true, 'message' => 'Reward marked as claimed.', 'redemption' => $redemption->load(['items', 'order'])];
            });
        } catch (QueryException $e) {
            if ($this->isUniqueViolation($e)) {
                return ['ok' => false, 'message' => 'This reward was just claimed.', 'redemption' => null];
            }
            throw $e;
        }
    }

    /**
     * Order for a product reward: normal order flow (stock check + deduction, queue
     * number, kitchen), the customer's name, a note saying it's a promo reward, and
     * the promo discount. Fully covered → marked paid; otherwise the rest is
     * collected in POS like any open order.
     */
    private function createRewardOrder(
        PromoEvent $event, Customer $customer, int $cardNo, PromoRedemption $redemption,
        array $qty, \Illuminate\Support\Collection $products, string $orderType,
    ): Order {
        $subtotal = 0.0;
        $items    = [];
        foreach ($qty as $id => $n) {
            if ($product = $products->get($id)) {
                $subtotal += (float) $product->price * $n;
                $items[]   = ['product_id' => $product->id, 'quantity' => $n];
            }
        }

        $discount = $event->rewardDiscountFor($subtotal);
        $coverage = $event->reward_discount_cap !== null
            ? "{$event->reward_discount_percent}% up to ₱".number_format((float) $event->reward_discount_cap, 2)
            : "{$event->reward_discount_percent}%";

        $order = $this->orders->createOrder([
            'order_type'       => in_array($orderType, ['dine_in', 'takeout'], true) ? $orderType : 'dine_in',
            'customer_name'    => $customer->name,
            'customer_contact' => $customer->phone,
            'discount_amount'  => $discount,
            'items'            => $items,
            'notes'            => "Promo reward: {$event->name} — card #{$cardNo} for {$customer->name} (reward #{$redemption->id}, {$coverage} covered)",
        ])->fresh();

        if ((float) $order->total_amount <= 0) {
            $order->update(['payment_status' => 'paid']);
        }

        return $order->fresh();
    }

    private function isRewardOrder(Order $order): bool
    {
        return PromoRedemption::where('order_id', $order->id)->exists();
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        $code = (string) ($e->errorInfo[0] ?? $e->getCode());
        $msg  = strtolower($e->getMessage());

        return $code === '23000' || $code === '23505'
            || str_contains($msg, 'unique') || str_contains($msg, 'duplicate');
    }
}
