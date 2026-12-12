<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PromoEvent;
use App\Models\PromoRedemption;
use App\Models\PromoStamp;
use App\Support\PromoRedeemCode;
use App\Services\PromoStampService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What a signed-in guest sees: their own details and their promo cards. Nothing else.
 */
class CustomerPortalController extends Controller
{
    public function __construct(private PromoStampService $stamps) {}

    public function dashboard(): Response
    {
        $customer = Auth::guard('customer')->user();
        $tz       = 'Asia/Manila';

        $stampTotals = PromoStamp::where('customer_id', $customer->id)
            ->selectRaw('promo_event_id, COUNT(*) as total')
            ->groupBy('promo_event_id')
            ->pluck('total', 'promo_event_id');

        $redeemedTotals = PromoRedemption::where('customer_id', $customer->id)
            ->selectRaw('promo_event_id, COUNT(*) as total')
            ->groupBy('promo_event_id')
            ->pluck('total', 'promo_event_id');

        $events = PromoEvent::query()
            ->where('is_active', true)
            ->where(function ($q) use ($stampTotals) {
                $q->where('starts_at', '<=', now())
                  ->orWhereIn('id', $stampTotals->keys());
            })
            ->orderByDesc('starts_at')
            ->get()
            ->filter(fn (PromoEvent $e) => $e->isClaimOpen() || $stampTotals->has($e->id))
            ->values();

        $cards = $events->map(function (PromoEvent $e) use ($customer, $stampTotals, $redeemedTotals, $tz) {
            $card = [
                'id'                 => $e->id,
                'slug'               => $e->slug,
                'name'               => $e->name,
                'type'               => $e->type,
                'description'        => $e->description,
                'terms'              => $e->terms,
                'reward_description' => $e->reward_description,
                'accent_color'       => $e->accent_color,
                'stamp_icon_url'     => $e->stampIconUrl(),
                'status'             => $e->status(),
                'starts_at'          => $e->starts_at->setTimezone($tz)->format('M d, Y'),
                'ends_at'            => $e->ends_at->setTimezone($tz)->format('M d, Y'),
                'claim_deadline'     => $e->claimDeadline()->setTimezone($tz)->format('M d, Y'),
                'progress'           => null,
                'history'            => [],
                'redemptions'        => [],
                'redeem_url'         => null,
                'redeem_code'        => null,
            ];

            if ($e->isStampCard()) {
                $card['progress'] = $this->stamps->cardProgress(
                    $e,
                    (int) ($stampTotals[$e->id] ?? 0),
                    (int) ($redeemedTotals[$e->id] ?? 0),
                );
                // QR the cashier scans: a short tamper-proof code inside a link
                // (the in-app scanner reads the code; a phone camera opens the link).
                // Each completed card has its own QR; it stops working once that card is claimed.
                if ($n = $card['progress']['claimable_card']) {
                    $card['redeem_url']  = PromoRedeemCode::url($e->id, $customer->id, $n);
                    $card['redeem_code'] = PromoRedeemCode::make($e->id, $customer->id, $n);
                }
                $card['redemptions'] = PromoRedemption::with('items')
                    ->where('promo_event_id', $e->id)
                    ->where('customer_id', $customer->id)
                    ->latest('redeemed_at')
                    ->limit(20)
                    ->get()
                    ->map(fn ($r) => [
                        'card_number' => $r->card_number,
                        'reward'      => $r->rewardSummary(),
                        'items'       => $r->rewardDetails()['items'],
                        'cash'        => (float) $r->cash_amount,
                        'redeemed_at' => $r->redeemed_at->setTimezone($tz)->format('M d, Y h:i A'),
                    ]);
                $card['history']  = $e->claims()
                    ->where('customer_id', $customer->id)
                    ->latest('claimed_at')
                    ->limit(20)
                    ->get()
                    ->map(fn ($c) => [
                        'order_id'   => $c->order_id,
                        'stamps'     => $c->stamps_count,
                        'claimed_at' => $c->claimed_at->setTimezone($tz)->format('M d, Y h:i A'),
                    ]);
            }

            return $card;
        });

        return Inertia::render('customer/Dashboard', [
            'codeClaim' => session('code_claim'),
            'customer' => [
                'name'         => $customer->name,
                'email'        => $customer->email,
                'phone'        => $customer->phone,
                'member_since' => $customer->created_at->setTimezone($tz)->format('M d, Y'),
                'total_stamps' => (int) $stampTotals->sum(),
            ],
            'cards' => $cards,
        ]);
    }

    /**
     * Claim stamps by typing the 7-character code the cashier read out (no printed
     * receipt). Same rules as scanning: paid order, promo period, once per receipt.
     * Wrong codes are rate-limited per customer to stop guessing.
     */
    public function claimCode(Request $request): RedirectResponse
    {
        $customer = Auth::guard('customer')->user();
        $code     = Order::normaliseClaimCode((string) $request->input('code'));
        $key      = 'claim-code:'.$customer->id;

        if (RateLimiter::tooManyAttempts($key, 8)) {
            return back()->with('code_claim', ['claimed' => [], 'error' => 'Too many wrong codes. Try again in '.ceil(RateLimiter::availableIn($key) / 60).' min.']);
        }

        $order = strlen($code) === 7 ? Order::where('claim_code', $code)->first() : null;
        if (! $order) {
            RateLimiter::hit($key, 600);

            return back()->with('code_claim', ['claimed' => [], 'error' => 'That code wasn\'t found. Check the 7 characters with the cashier.']);
        }

        $result = $this->stamps->claimAll($customer, $order);

        // "Already claimed" only matters to the person entering it here.
        if (! $result['claimed'] && ! $result['error'] && $result['skipped']) {
            $result['error'] = $result['skipped'][0]['reason'];
        }

        return back()->with('code_claim', ['claimed' => $result['claimed'], 'error' => $result['error']]);
    }

    /** Claim button on the scanned receipt. */
    public function claim(Request $request, string $token): RedirectResponse
    {
        $order    = Order::where('public_token', $token)->firstOrFail();
        $customer = Auth::guard('customer')->user();

        if (! $customer) {
            return redirect()->route('customer.login', ['claim' => $order->public_token]);
        }

        return redirect()->route('public.orders.show', $order->public_token)
            ->with('promo_claim', $this->stamps->claimAll($customer, $order));
    }
}
