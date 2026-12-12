<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PromoClaim;
use App\Models\PromoEvent;
use App\Models\PromoRedemption;
use App\Models\PromoRedemptionItem;
use App\Models\PromoStamp;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reports → Promos. Everything for a date range, optionally one promo.
 *
 * Money terms:
 *  - participant sales: total of paid orders whose receipt was claimed for stamps
 *  - reward cost: discount given on reward orders + cash rewards (what the promo cost)
 */
class PromoReportController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user?->hasAnyRole('admin') && ! $user?->hasPermissionTo('view reports')) {
            abort(403, 'Unauthorized');
        }

        $data = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to'   => ['nullable', 'date'],
            'promo_id'  => ['nullable', 'integer', 'exists:promo_events,id'],
        ]);
        $start   = Carbon::parse($data['date_from'] ?? now()->subDays(29)->toDateString())->startOfDay();
        $end     = Carbon::parse($data['date_to'] ?? now()->toDateString())->endOfDay();
        $promoId = $data['promo_id'] ?? null;
        $event   = $promoId ? PromoEvent::find($promoId) : null;

        $rewardOrderIds = PromoRedemption::whereNotNull('order_id')->pluck('order_id');

        // ── Scoped base queries ───────────────────────────────────────────────
        $claims = fn () => PromoClaim::query()
            ->when($promoId, fn ($q) => $q->where('promo_event_id', $promoId))
            ->whereBetween('claimed_at', [$start, $end]);
        $redemptions = fn () => PromoRedemption::query()
            ->when($promoId, fn ($q) => $q->where('promo_event_id', $promoId))
            ->whereBetween('redeemed_at', [$start, $end]);
        $paidOrders = fn () => Order::query()
            ->where('payment_status', 'paid')
            ->where('status', '!=', 'cancelled')
            ->whereNotIn('id', $rewardOrderIds)
            ->whereBetween('created_at', [$start, $end]);

        // ── Summary ───────────────────────────────────────────────────────────
        $receipts   = (clone $claims())->distinct('order_id')->count('order_id');
        $stamps     = (int) (clone $claims())->sum('stamps_count');
        $active     = (clone $claims())->distinct('customer_id')->count('customer_id');
        $repeaters  = (clone $claims())->select('customer_id')->groupBy('customer_id')->havingRaw('COUNT(DISTINCT order_id) >= 2')->get()->count();
        $newCustomers = Customer::whereBetween('created_at', [$start, $end])->count();

        $paidCount  = (clone $paidOrders())->count();
        $paidTotal  = (float) (clone $paidOrders())->sum('total_amount');
        $claimedOrderIds = (clone $claims())->distinct()->pluck('order_id');
        $partOrders = (clone $paidOrders())->whereIn('id', $claimedOrderIds);
        $partCount  = (clone $partOrders)->count();
        $partSales  = (float) (clone $partOrders)->sum('total_amount');
        $otherCount = $paidCount - $partCount;
        $otherSales = $paidTotal - $partSales;

        $redemptionIds = (clone $redemptions())->pluck('id');
        $rewardsGiven  = $redemptionIds->count();
        $cash          = (float) (clone $redemptions())->sum('cash_amount');
        $rewardOrders  = Order::whereIn('id', (clone $redemptions())->whereNotNull('order_id')->pluck('order_id'));
        $discount      = (float) (clone $rewardOrders)->sum('discount_amount');
        $rewardPaid    = (float) (clone $rewardOrders)->sum('total_amount');
        $productValue  = (float) PromoRedemptionItem::whereIn('promo_redemption_id', $redemptionIds)->sum(DB::raw('quantity * unit_price'));
        $cost          = $discount + $cash;

        $summary = [
            'new_customers'       => $newCustomers,
            'active_customers'    => $active,
            'repeat_customers'    => $repeaters,
            'repeat_rate'         => $active ? round($repeaters / $active * 100, 1) : 0,
            'receipts_claimed'    => $receipts,
            'stamps_issued'       => $stamps,
            'paid_orders'         => $paidCount,
            'claim_rate'          => $paidCount ? round($partCount / $paidCount * 100, 1) : 0,
            'participant_sales'   => round($partSales, 2),
            'participant_share'   => $paidTotal > 0 ? round($partSales / $paidTotal * 100, 1) : 0,
            'avg_ticket_members'  => $partCount ? round($partSales / $partCount, 2) : 0,
            'avg_ticket_others'   => $otherCount > 0 ? round($otherSales / $otherCount, 2) : 0,
            'rewards_given'       => $rewardsGiven,
            'reward_product_value'=> round($productValue, 2),
            'reward_discount'     => round($discount, 2),
            'reward_cash'         => round($cash, 2),
            'reward_customer_paid'=> round($rewardPaid, 2),
            'reward_cost'         => round($cost, 2),
            'cost_pct_of_sales'   => $partSales > 0 ? round($cost / $partSales * 100, 1) : 0,
            'cost_per_stamp'      => $stamps ? round($cost / $stamps, 2) : 0,
        ];

        // ── Daily trend ───────────────────────────────────────────────────────
        $byDay = fn ($q, string $col, string $agg) => $q->selectRaw("DATE($col) as d, $agg as v")->groupByRaw("DATE($col)")->pluck('v', 'd');
        $dStamps   = $byDay($claims(), 'claimed_at', 'SUM(stamps_count)');
        $dReceipts = $byDay($claims(), 'claimed_at', 'COUNT(*)');
        $dRewards  = $byDay($redemptions(), 'redeemed_at', 'COUNT(*)');
        $dSignups  = $byDay(Customer::whereBetween('created_at', [$start, $end]), 'created_at', 'COUNT(*)');
        $daily = collect(CarbonPeriod::create($start->copy()->startOfDay(), $end->copy()->startOfDay()))
            ->map(fn ($d) => [
                'date'     => $d->toDateString(),
                'stamps'   => (int) ($dStamps[$d->toDateString()] ?? 0),
                'receipts' => (int) ($dReceipts[$d->toDateString()] ?? 0),
                'rewards'  => (int) ($dRewards[$d->toDateString()] ?? 0),
                'signups'  => (int) ($dSignups[$d->toDateString()] ?? 0),
            ])->values();

        return response()->json([
            'period'      => ['start' => $start->toDateString(), 'end' => $end->toDateString()],
            'promo'       => $event?->only(['id', 'name', 'stamps_required', 'reward_description']),
            'promos'      => PromoEvent::orderByDesc('starts_at')->get(['id', 'name'])->map->only(['id', 'name']),
            'summary'     => $summary,
            'daily'       => $daily,
            'funnel'      => $this->funnel($promoId),
            'by_promo'    => $this->byPromo($start, $end),
            'top_customers'   => $this->topCustomers($claims(), $redemptions()),
            'reward_products' => PromoRedemptionItem::whereIn('promo_redemption_id', $redemptionIds)
                ->selectRaw('product_name, SUM(quantity) as qty, SUM(quantity * unit_price) as value')
                ->groupBy('product_name')->orderByDesc('qty')->limit(10)->get()
                ->map(fn ($r) => ['name' => $r->product_name, 'qty' => (int) $r->qty, 'value' => round((float) $r->value, 2)]),
            'outstanding' => $this->outstanding($promoId),
        ]);
    }

    /**
     * All-time journey: signed up → claimed a receipt → completed a card → got a reward.
     */
    private function funnel(?int $promoId): array
    {
        $events = PromoEvent::where('type', PromoEvent::TYPE_STAMP_CARD)
            ->when($promoId, fn ($q) => $q->whereKey($promoId))->get()->keyBy('id');

        $stampRows = PromoStamp::whereIn('promo_event_id', $events->keys())
            ->selectRaw('promo_event_id, customer_id, COUNT(*) as n')->groupBy('promo_event_id', 'customer_id')->get();

        $claimed   = $stampRows->pluck('customer_id')->unique()->count();
        $completed = $stampRows->filter(fn ($r) => $r->n >= max(1, (int) $events[$r->promo_event_id]->stamps_required))
            ->pluck('customer_id')->unique()->count();
        $redeemed  = PromoRedemption::whereIn('promo_event_id', $events->keys())->distinct('customer_id')->count('customer_id');

        return [
            ['label' => 'Signed up',          'value' => Customer::count()],
            ['label' => 'Claimed a receipt',  'value' => $claimed],
            ['label' => 'Completed a card',   'value' => $completed],
            ['label' => 'Got a reward',       'value' => $redeemed],
        ];
    }

    private function byPromo(Carbon $start, Carbon $end): array
    {
        return PromoEvent::orderByDesc('starts_at')->get()->map(function (PromoEvent $e) use ($start, $end) {
            $c = PromoClaim::where('promo_event_id', $e->id)->whereBetween('claimed_at', [$start, $end]);
            $r = PromoRedemption::where('promo_event_id', $e->id)->whereBetween('redeemed_at', [$start, $end]);
            $orderIds   = (clone $c)->pluck('order_id');
            $rewardOIds = (clone $r)->whereNotNull('order_id')->pluck('order_id');
            $cost = (float) Order::whereIn('id', $rewardOIds)->sum('discount_amount') + (float) (clone $r)->sum('cash_amount');
            $sales = (float) Order::whereIn('id', $orderIds)->where('payment_status', 'paid')->sum('total_amount');

            return [
                'id'        => $e->id,
                'name'      => $e->name,
                'status'    => $e->status(),
                'receipts'  => (clone $c)->count(),
                'stamps'    => (int) (clone $c)->sum('stamps_count'),
                'customers' => (clone $c)->distinct('customer_id')->count('customer_id'),
                'rewards'   => (clone $r)->count(),
                'sales'     => round($sales, 2),
                'cost'      => round($cost, 2),
            ];
        })->values()->all();
    }

    private function topCustomers($claimsQuery, $redemptionsQuery): array
    {
        $rows = (clone $claimsQuery)
            ->selectRaw('customer_id, COUNT(DISTINCT order_id) as receipts, SUM(stamps_count) as stamps')
            ->groupBy('customer_id')->orderByDesc('stamps')->limit(10)->get();
        if ($rows->isEmpty()) {
            return [];
        }
        $names   = Customer::whereIn('id', $rows->pluck('customer_id'))->pluck('name', 'id');
        $rewards = (clone $redemptionsQuery)->whereIn('customer_id', $rows->pluck('customer_id'))
            ->selectRaw('customer_id, COUNT(*) as n')->groupBy('customer_id')->pluck('n', 'customer_id');
        // Spend = total of each customer's distinct claimed orders (an order claimed for
        // two promos counts once).
        $pairs  = (clone $claimsQuery)->whereIn('customer_id', $rows->pluck('customer_id'))
            ->select('customer_id', 'order_id')->distinct()->get();
        $totals = Order::whereIn('id', $pairs->pluck('order_id')->unique())->pluck('total_amount', 'id');
        $spend  = $pairs->groupBy('customer_id')->map(fn ($p) => $p->sum(fn ($x) => (float) ($totals[$x->order_id] ?? 0)));

        return $rows->map(fn ($r) => [
            'name'     => $names[$r->customer_id] ?? 'Customer',
            'receipts' => (int) $r->receipts,
            'stamps'   => (int) $r->stamps,
            'rewards'  => (int) ($rewards[$r->customer_id] ?? 0),
            'spend'    => round((float) ($spend[$r->customer_id] ?? 0), 2),
        ])->values()->all();
    }

    /** Completed cards whose reward hasn't been claimed yet (a liability to plan for). */
    private function outstanding(?int $promoId): array
    {
        $events = PromoEvent::where('type', PromoEvent::TYPE_STAMP_CARD)
            ->when($promoId, fn ($q) => $q->whereKey($promoId))->get()->keyBy('id');
        $stamps = PromoStamp::whereIn('promo_event_id', $events->keys())
            ->selectRaw('promo_event_id, customer_id, COUNT(*) as n')->groupBy('promo_event_id', 'customer_id')->get();
        $redeemed = PromoRedemption::whereIn('promo_event_id', $events->keys())
            ->selectRaw('promo_event_id, customer_id, COUNT(*) as n')->groupBy('promo_event_id', 'customer_id')->get()
            ->keyBy(fn ($r) => $r->promo_event_id.'-'.$r->customer_id);

        $waiting = 0;
        $customers = 0;
        foreach ($stamps as $row) {
            $req   = max(1, (int) $events[$row->promo_event_id]->stamps_required);
            $avail = intdiv((int) $row->n, $req) - (int) ($redeemed[$row->promo_event_id.'-'.$row->customer_id]->n ?? 0);
            if ($avail > 0) {
                $waiting += $avail;
                $customers++;
            }
        }

        return ['rewards' => $waiting, 'customers' => $customers];
    }
}
