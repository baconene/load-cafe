<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\PromoStampService;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class PublicOrderController extends Controller
{
    public function show(string $token, PromoStampService $stamps): Response
    {
        $order = Order::with(['items.product', 'user', 'queueNumber', 'payments.tender'])
            ->where('public_token', $token)
            ->firstOrFail();

        $payment        = $order->payments->where('status', 'completed')->first()
                       ?? $order->payments->sortByDesc('created_at')->first();
        $amountTendered = (float) ($payment?->amount ?? $order->total_amount);
        $change         = max(0.0, $amountTendered - (float) $order->total_amount);

        $customer = Auth::guard('customer')->user();

        return Inertia::render('PublicOrderPage', [
            // A claimed receipt reads as a normal receipt: claimed promos are left
            // out entirely. Only promos this receipt can still earn are sent.
            'promo' => [
                'token'        => $order->public_token,
                'customer'     => $customer ? ['name' => $customer->name] : null,
                'block_reason' => $stamps->orderBlockReason($order),
                'result'       => $this->claimResult(session('promo_claim')),
                'events'       => $stamps->eligibilityFor($order, $customer)
                    ->reject(fn ($row) => $row['claimed'])
                    ->map(fn ($row) => [
                        'id'                 => $row['event']->id,
                        'slug'               => $row['event']->slug,
                        'name'               => $row['event']->name,
                        'reward_description' => $row['event']->reward_description,
                        'stamps_required'    => $row['event']->stamps_required,
                        'ends_at'            => $row['event']->ends_at->setTimezone('Asia/Manila')->format('M d, Y'),
                        'accent_color'       => $row['event']->accent_color,
                        'stamps'             => $row['stamps'],
                    ])->values(),
            ],

            'order' => [
                'id'               => $order->id,
                'queue_number'     => $order->queueNumber?->number,
                'order_type'       => $order->order_type,
                'status'           => $order->status,
                'payment_status'   => $order->payment_status,
                'table_number'     => $order->table_number,
                'customer_name'    => $order->customer_name,
                'customer_contact' => $order->customer_contact,
                'customer_address' => $order->customer_address,
                'notes'            => $order->notes,
                'subtotal'         => (float) $order->subtotal,
                'discount_amount'  => (float) $order->discount_amount,
                'tax_amount'       => (float) $order->tax_amount,
                'total_amount'     => (float) $order->total_amount,
                'cashier'          => $order->user?->name,
                'created_at'       => $order->created_at?->setTimezone('Asia/Manila')->format('M d, Y h:i A'),
                'items'            => $order->items->map(fn ($item) => [
                    'name'       => $item->product?->name ?? 'Unknown Item',
                    'quantity'   => $item->quantity,
                    'unit_price' => (float) $item->unit_price,
                    'subtotal'   => (float) $item->subtotal,
                ])->values(),
                'payment' => $payment ? [
                    'method'    => $payment->tender?->name ?? $payment->method ?? 'Cash',
                    'amount'    => $amountTendered,
                    'change'    => $change,
                    'status'    => $payment->status,
                ] : null,
            ],
        ]);
    }

    /**
     * Only the outcome of a claim just made on this device: stamps added, or a
     * problem such as an unpaid order. "Already claimed" is never shown.
     */
    private function claimResult(?array $result): ?array
    {
        if (! $result) {
            return null;
        }
        if (! empty($result['claimed'])) {
            return ['claimed' => $result['claimed'], 'error' => null];
        }
        if (! empty($result['error'])) {
            return ['claimed' => [], 'error' => $result['error']];
        }

        return null;
    }
}
