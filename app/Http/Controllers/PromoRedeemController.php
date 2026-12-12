<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\PromoEvent;
use App\Models\PromoRedemption;
use App\Services\PromoStampService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Cashier scans the QR on a customer's stamp card and marks the reward as claimed.
 *
 * The QR holds a signed URL (customer + event), so it can't be edited to point at
 * someone else's card. Only signed-in staff (cashier/admin) can open it.
 */
class PromoRedeemController extends Controller
{
    public function __construct(private PromoStampService $stamps) {}

    public function show(Request $request, PromoEvent $promoEvent, Customer $customer): Response
    {
        $tz = 'Asia/Manila';

        return Inertia::render('PromoRedeemPage', [
            'event' => [
                'id'                 => $promoEvent->id,
                'name'               => $promoEvent->name,
                'reward_description' => $promoEvent->reward_description,
                'accent_color'       => $promoEvent->accent_color,
                'status'             => $promoEvent->status(),
                'is_stamp_card'      => $promoEvent->isStampCard(),
            ],
            'customer' => [
                'name'  => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone,
            ],
            'progress'    => $this->stamps->customerProgress($promoEvent, $customer),
            'redemptions' => PromoRedemption::with('cashier:id,name')
                ->where('promo_event_id', $promoEvent->id)
                ->where('customer_id', $customer->id)
                ->latest('redeemed_at')
                ->limit(10)
                ->get()
                ->map(fn ($r) => [
                    'card_number' => $r->card_number,
                    'cashier'     => $r->cashier?->name,
                    'redeemed_at' => $r->redeemed_at->setTimezone($tz)->format('M d, Y h:i A'),
                ]),
            // Post back to the same signed URL so the signature is checked again.
            'redeemUrl' => $request->getRequestUri(),
            'result'    => session('promo_redeem'),
        ]);
    }

    public function store(Request $request, PromoEvent $promoEvent, Customer $customer): RedirectResponse
    {
        $result = $this->stamps->redeem($promoEvent, $customer, $request->user());

        return redirect()->to($request->getRequestUri())->with('promo_redeem', [
            'ok'      => $result['ok'],
            'message' => $result['message'],
        ]);
    }
}
