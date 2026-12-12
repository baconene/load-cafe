<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Product;
use App\Models\PromoEvent;
use App\Models\PromoRedemption;
use App\Services\PromoStampService;
use App\Support\PromoRedeemCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Cashier approves a stamp-card reward from the customer's QR.
 *
 * Two ways in (both staff-only: cashier/admin):
 *  - the QR link opened by a phone camera  → /promos/redeem/{event}/{customer}?code=…
 *  - the in-app scanner (/promos/scan)     → POST /promos/redeem/lookup and /promos/redeem/approve
 *
 * The code is checked every time, so a link or code can't be edited to point at
 * someone else's card.
 */
class PromoRedeemController extends Controller
{
    public function __construct(private PromoStampService $stamps) {}

    // ── QR link opened directly ─────────────────────────────────────────────

    public function show(Request $request, int $promoEvent, int $customer): Response
    {
        $card = $this->resolve($request->fullUrl(), $promoEvent, $customer);

        return Inertia::render('PromoRedeemPage', $card
            ? $this->present(...$card) + [
                'products'  => $this->productList(),
                'redeemUrl' => $request->getRequestUri(),
                'result'    => session('promo_redeem'),
                'invalid'   => false,
            ]
            : ['invalid' => true]);
    }

    public function store(Request $request, int $promoEvent, int $customer): RedirectResponse
    {
        $card = $this->resolve($request->fullUrl(), $promoEvent, $customer);
        abort_unless($card, 403, 'This reward code is not valid.');

        $result = $this->stamps->redeem($card[0], $card[1], $request->user(), null, $card[2], $this->validatedReward($request));

        return redirect()->to($request->getRequestUri())->with('promo_redeem', [
            'ok'      => $result['ok'],
            'message' => $result['message'],
        ]);
    }

    // ── In-app scanner ──────────────────────────────────────────────────────

    public function scanner(): Response
    {
        return Inertia::render('PromoScanPage', ['products' => $this->productList()]);
    }

    /** Scanned QR text or typed code → the customer's card. */
    public function lookup(Request $request): JsonResponse
    {
        $card = $this->fromCode($request->validate(['code' => ['required', 'string', 'max:500']])['code']);

        if (! $card) {
            return response()->json(['message' => 'That code isn\'t a valid reward QR. Ask the customer to refresh their stamp card and try again.'], 422);
        }

        return response()->json(['data' => $this->present(...$card)]);
    }

    /** Approve (mark claimed) one reward for the scanned card. */
    public function approve(Request $request): JsonResponse
    {
        $card = $this->fromCode($request->validate(['code' => ['required', 'string', 'max:500']])['code']);

        if (! $card) {
            return response()->json(['message' => 'That code isn\'t a valid reward QR.'], 422);
        }

        $result = $this->stamps->redeem($card[0], $card[1], $request->user(), null, $card[2], $this->validatedReward($request));

        return response()->json([
            'ok'      => $result['ok'],
            'message' => $result['message'],
            'data'    => $this->present(...$card),
        ], $result['ok'] ? 200 : 409);
    }

    // ── Helpers ─────────────────────────────────────────────────────────────

    /**
     * What the cashier gave: products (searchable list, several allowed) and/or cash.
     * At least one is required so every reward is recorded.
     */
    private function validatedReward(Request $request): array
    {
        $data = $request->validate([
            'items'              => ['nullable', 'array', 'max:20'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity'   => ['required', 'integer', 'min:1', 'max:50'],
            'cash_amount'        => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'notes'              => ['nullable', 'string', 'max:255'],
            'order_type'         => ['nullable', 'in:dine_in,takeout'],
        ], [], ['items.*.product_id' => 'product', 'cash_amount' => 'cash amount']);

        $items = array_values($data['items'] ?? []);
        $cash  = (float) ($data['cash_amount'] ?? 0);

        if (! $items && $cash <= 0) {
            throw ValidationException::withMessages([
                'reward' => 'Add the product(s) you gave, or a cash amount, to record the reward.',
            ]);
        }

        return ['items' => $items, 'cash' => $cash, 'notes' => $data['notes'] ?? null, 'order_type' => $data['order_type'] ?? 'dine_in'];
    }

    /** Active products for the searchable reward picker. */
    private function productList(): array
    {
        return Product::where('is_active', true)
            ->with('category:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'price', 'category_id'])
            ->map(fn ($p) => [
                'id'       => $p->id,
                'name'     => $p->name,
                'price'    => (float) $p->price,
                'category' => $p->category?->name,
            ])
            ->values()
            ->all();
    }

    /** @return array{0:PromoEvent,1:Customer,2:int}|null */
    private function resolve(string $url, int $eventId, int $customerId): ?array
    {
        $parsed = PromoRedeemCode::parse($url);
        if (! $parsed || $parsed[0] !== $eventId || $parsed[1] !== $customerId) {
            return null;
        }

        return $this->load($parsed);
    }

    /** @return array{0:PromoEvent,1:Customer,2:int}|null */
    private function fromCode(string $code): ?array
    {
        $parsed = PromoRedeemCode::parse($code);

        return $parsed ? $this->load($parsed) : null;
    }

    /** @return array{0:PromoEvent,1:Customer,2:int}|null */
    private function load(array $ids): ?array
    {
        $event    = PromoEvent::find($ids[0]);
        $customer = Customer::find($ids[1]);

        return $event && $customer ? [$event, $customer, $ids[2]] : null;
    }

    private function present(PromoEvent $event, Customer $customer, int $cardNumber): array
    {
        $tz       = 'Asia/Manila';
        $progress = $this->stamps->customerProgress($event, $customer);
        $claimed  = PromoRedemption::with('cashier:id,name')
            ->where('promo_event_id', $event->id)
            ->where('customer_id', $customer->id)
            ->where('card_number', $cardNumber)
            ->first();

        // ready: this card is complete and waiting · claimed: already given · not_ready: not full yet
        $state = $claimed ? 'claimed' : ($cardNumber === $progress['claimable_card'] ? 'ready' : 'not_ready');

        return [
            'code'  => PromoRedeemCode::make($event->id, $customer->id, $cardNumber),
            'card'  => [
                'number'     => $cardNumber,
                'state'      => $state,
                'claimed_at' => $claimed?->redeemed_at->setTimezone($tz)->format('M d, Y h:i A'),
                'claimed_by' => $claimed?->cashier?->name,
                'reward'     => $claimed?->load(['items', 'order'])->rewardDetails(),
            ],
            'event' => [
                'id'                 => $event->id,
                'name'               => $event->name,
                'reward_description' => $event->reward_description,
                'accent_color'       => $event->accent_color,
                'status'             => $event->status(),
                'is_stamp_card'      => $event->isStampCard(),
                'reward_products'    => $event->rewardProducts(),
                'reward_cash_amount' => $event->reward_cash_amount !== null ? (float) $event->reward_cash_amount : null,
                // How much of a product reward the promo covers (the reward order's discount)
                'reward_discount_percent' => (int) ($event->reward_discount_percent ?? 100),
                'reward_discount_cap'     => $event->reward_discount_cap !== null ? (float) $event->reward_discount_cap : null,
            ],
            'customer' => [
                'name'  => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone,
            ],
            'progress'    => $progress,
            'redemptions' => PromoRedemption::with(['cashier:id,name', 'items', 'order'])
                ->where('promo_event_id', $event->id)
                ->where('customer_id', $customer->id)
                ->latest('redeemed_at')
                ->limit(10)
                ->get()
                ->map(fn ($r) => [
                    'card_number' => $r->card_number,
                    'cashier'     => $r->cashier?->name,
                    'redeemed_at' => $r->redeemed_at->setTimezone($tz)->format('M d, Y h:i A'),
                    'reward'      => $r->rewardDetails(),
                ]),
        ];
    }
}
