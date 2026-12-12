<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\PromoClaim;
use App\Models\PromoRedemption;
use App\Services\PromoStampService;
use Illuminate\Support\Carbon;
use App\Models\PromoEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Admin management of promos & events. */
class PromoEventController extends Controller
{
    public function index(): JsonResponse
    {
        $customers = PromoClaim::query()
            ->selectRaw('promo_event_id, COUNT(DISTINCT customer_id) as total')
            ->groupBy('promo_event_id')
            ->pluck('total', 'promo_event_id');

        $events = PromoEvent::query()
            ->withCount(['claims', 'stamps', 'redemptions'])
            ->orderByDesc('starts_at')
            ->get()
            ->map(fn (PromoEvent $e) => $this->present($e) + ['customers_count' => (int) ($customers[$e->id] ?? 0)]);

        return response()->json(['data' => $events]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $data['slug'] = $this->uniqueSlug($data['name']);

        $event = PromoEvent::create($data);

        return response()->json(['data' => $this->present($event->loadCount(['claims', 'stamps', 'redemptions']))], 201);
    }

    public function update(Request $request, PromoEvent $promoEvent): JsonResponse
    {
        $promoEvent->update($this->validated($request));

        return response()->json(['data' => $this->present($promoEvent->loadCount(['claims', 'stamps', 'redemptions']))]);
    }

    public function destroy(PromoEvent $promoEvent): JsonResponse
    {
        // Keep the audit trail: an event that already has claims is only switched off.
        if ($promoEvent->claims()->exists()) {
            $promoEvent->update(['is_active' => false]);

            return response()->json(['message' => 'This event already has claims, so it was deactivated instead of deleted.']);
        }

        $promoEvent->delete();

        return response()->json(['message' => 'Event deleted.']);
    }

    public function claims(PromoEvent $promoEvent): JsonResponse
    {
        $claims = $promoEvent->claims()
            ->with('customer:id,name,email')
            ->latest('claimed_at')
            ->limit(200)
            ->get()
            ->map(fn ($c) => [
                'id'         => $c->id,
                'order_id'   => $c->order_id,
                'stamps'     => $c->stamps_count,
                'customer'   => $c->customer?->only(['id', 'name', 'email']),
                'claimed_at' => $c->claimed_at->setTimezone('Asia/Manila')->format('M d, Y h:i A'),
            ]);

        return response()->json(['data' => $claims]);
    }

    /**
     * Every customer on this promo with their card status:
     * stamps, completed cards, rewards claimed / waiting.
     */
    public function customers(PromoEvent $promoEvent, PromoStampService $stamps): JsonResponse
    {
        $tz = 'Asia/Manila';

        $claimStats = PromoClaim::query()
            ->where('promo_event_id', $promoEvent->id)
            ->selectRaw('customer_id, COUNT(*) as receipts, SUM(stamps_count) as stamps, MAX(claimed_at) as last_claimed_at')
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        $redeemStats = PromoRedemption::query()
            ->where('promo_event_id', $promoEvent->id)
            ->selectRaw('customer_id, COUNT(*) as redeemed, MAX(redeemed_at) as last_redeemed_at')
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        $rows = Customer::whereIn('id', $claimStats->keys()->merge($redeemStats->keys())->unique())
            ->get(['id', 'name', 'email', 'phone'])
            ->map(function (Customer $c) use ($promoEvent, $stamps, $claimStats, $redeemStats, $tz) {
                $claim    = $claimStats->get($c->id);
                $redeem   = $redeemStats->get($c->id);
                $progress = $stamps->cardProgress($promoEvent, (int) ($claim->stamps ?? 0), (int) ($redeem->redeemed ?? 0));

                $status = $progress['rewards_available'] > 0 ? 'reward_ready'
                    : ($progress['rewards_redeemed'] > 0 ? 'claimed' : 'in_progress');

                $fmt = fn ($v) => $v ? Carbon::parse($v)->setTimezone($tz)->format('M d, Y h:i A') : null;

                return [
                    'id'               => $c->id,
                    'name'             => $c->name,
                    'email'            => $c->email,
                    'phone'            => $c->phone,
                    'receipts'         => (int) ($claim->receipts ?? 0),
                    'status'           => $status,
                    'progress'         => $progress,
                    'last_claimed_at'  => $fmt($claim->last_claimed_at ?? null),
                    'last_redeemed_at' => $fmt($redeem->last_redeemed_at ?? null),
                    '_sort'            => max((string) ($claim->last_claimed_at ?? ''), (string) ($redeem->last_redeemed_at ?? '')),
                ];
            })
            ->sortByDesc('_sort')
            ->map(fn ($r) => collect($r)->except('_sort')->all())
            ->values();

        return response()->json(['data' => $rows]);
    }

    /** One customer's receipts and rewards for this promo. */
    public function customer(PromoEvent $promoEvent, Customer $customer): JsonResponse
    {
        $tz = 'Asia/Manila';

        return response()->json(['data' => [
            'receipts' => PromoClaim::where('promo_event_id', $promoEvent->id)
                ->where('customer_id', $customer->id)
                ->latest('claimed_at')
                ->get()
                ->map(fn ($c) => [
                    'order_id'   => $c->order_id,
                    'stamps'     => $c->stamps_count,
                    'claimed_at' => $c->claimed_at->setTimezone($tz)->format('M d, Y h:i A'),
                ]),
            'rewards' => PromoRedemption::with(['cashier:id,name', 'items', 'order'])
                ->where('promo_event_id', $promoEvent->id)
                ->where('customer_id', $customer->id)
                ->latest('redeemed_at')
                ->get()
                ->map(fn ($r) => [
                    'card_number' => $r->card_number,
                    'reward'      => $r->rewardSummary(),
                    'items'       => $r->rewardDetails()['items'],
                    'cash'        => (float) $r->cash_amount,
                    'order_id'    => $r->order_id,
                    'cashier'     => $r->cashier?->name,
                    'redeemed_at' => $r->redeemed_at->setTimezone($tz)->format('M d, Y h:i A'),
                ]),
        ]]);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name'                    => ['required', 'string', 'max:150'],
            'type'                    => ['required', Rule::in(PromoEvent::TYPES)],
            'description'             => ['nullable', 'string', 'max:2000'],
            'terms'                   => ['nullable', 'string', 'max:4000'],
            'starts_at'               => ['required', 'date'],
            'ends_at'                 => ['required', 'date', 'after:starts_at'],
            'claim_grace_days'        => ['nullable', 'integer', 'min:0', 'max:365'],
            'stamps_required'         => ['nullable', 'required_if:type,stamp_card', 'integer', 'min:1', 'max:100'],
            'reward_description'      => ['nullable', 'string', 'max:255'],
            'eligible_category_ids'   => ['nullable', 'array'],
            'eligible_category_ids.*' => ['integer', 'exists:categories,id'],
            'max_stamps_per_order'    => ['nullable', 'integer', 'min:1', 'max:100'],
            'reward_product_ids'      => ['nullable', 'array', 'max:20'],
            'reward_product_ids.*'    => ['integer', 'exists:products,id'],
            'reward_cash_amount'      => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'reward_discount_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'reward_discount_cap'     => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'accent_color'            => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'is_active'               => ['boolean'],
        ]);

        $data['claim_grace_days']      = (int) ($data['claim_grace_days'] ?? 0);
        $data['eligible_category_ids'] = ! empty($data['eligible_category_ids']) ? array_values($data['eligible_category_ids']) : null;
        $data['reward_product_ids']    = ! empty($data['reward_product_ids']) ? array_values(array_unique(array_map('intval', $data['reward_product_ids']))) : null;
        $data['reward_cash_amount']    = isset($data['reward_cash_amount']) && (float) $data['reward_cash_amount'] > 0 ? $data['reward_cash_amount'] : null;
        $data['reward_discount_percent'] = (int) ($data['reward_discount_percent'] ?? 100);
        $data['reward_discount_cap']   = isset($data['reward_discount_cap']) && $data['reward_discount_cap'] !== '' ? $data['reward_discount_cap'] : null;

        return $data;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'promo';
        $slug = $base;
        $n    = 2;
        while (PromoEvent::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }

    /**
     * Upload the stamp image shown in each filled stamp on customer cards.
     * POST (multipart) — PHP can't read files from a PUT body.
     */
    public function uploadStampIcon(Request $request, PromoEvent $promoEvent): JsonResponse
    {
        $request->validate([
            // No SVG: it can carry scripts. Small square PNGs with transparency look best.
            'icon' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:min_width=32,min_height=32,max_width=2000,max_height=2000'],
        ]);

        $old = $promoEvent->stamp_icon_path;
        $promoEvent->update(['stamp_icon_path' => $request->file('icon')->store('promo-stamps', 'public')]);
        if ($old) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($old);
        }

        return response()->json(['data' => $this->present($promoEvent->loadCount(['claims', 'stamps', 'redemptions']))]);
    }

    /** Back to the default cup icon. */
    public function removeStampIcon(PromoEvent $promoEvent): JsonResponse
    {
        if ($promoEvent->stamp_icon_path) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($promoEvent->stamp_icon_path);
            $promoEvent->update(['stamp_icon_path' => null]);
        }

        return response()->json(['data' => $this->present($promoEvent->loadCount(['claims', 'stamps', 'redemptions']))]);
    }

    private function present(PromoEvent $e): array
    {
        return [
            'id'                    => $e->id,
            'name'                  => $e->name,
            'slug'                  => $e->slug,
            'type'                  => $e->type,
            'description'           => $e->description,
            'terms'                 => $e->terms,
            // Sent as Manila local time for <input type="datetime-local">
            'starts_at'             => $e->starts_at->setTimezone('Asia/Manila')->format('Y-m-d\TH:i'),
            'ends_at'               => $e->ends_at->setTimezone('Asia/Manila')->format('Y-m-d\TH:i'),
            'claim_grace_days'      => $e->claim_grace_days,
            'stamps_required'       => $e->stamps_required,
            'reward_description'    => $e->reward_description,
            'eligible_category_ids' => $e->eligible_category_ids ?? [],
            'max_stamps_per_order'  => $e->max_stamps_per_order,
            'reward_product_ids'    => array_map('intval', $e->reward_product_ids ?? []),
            'reward_cash_amount'    => $e->reward_cash_amount !== null ? (float) $e->reward_cash_amount : null,
            'reward_discount_percent' => (int) ($e->reward_discount_percent ?? 100),
            'reward_discount_cap'   => $e->reward_discount_cap !== null ? (float) $e->reward_discount_cap : null,
            'accent_color'          => $e->accent_color,
            'stamp_icon_url'        => $e->stampIconUrl(),
            'is_active'             => $e->is_active,
            'status'                => $e->status(),
            'claims_count'          => $e->claims_count ?? 0,
            'stamps_count'          => $e->stamps_count ?? 0,
            'redemptions_count'     => $e->redemptions_count ?? 0,
        ];
    }
}
