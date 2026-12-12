<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\PromoEvent;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public "how to join" page for one promo, at /promo/{slug} (each promo has its
 * own link and QR). Everything shown is generated from the promo's setup, so the
 * mechanics always match what the system actually does.
 */
class PublicPromoController extends Controller
{
    public function show(string $slug): Response
    {
        $event = PromoEvent::where('slug', $slug)->where('is_active', true)->firstOrFail();
        $tz    = 'Asia/Manila';
        $peso  = fn ($v) => '₱'.number_format((float) $v, 2);

        $categories = $event->eligible_category_ids
            ? Category::whereIn('id', $event->eligible_category_ids)->orderBy('name')->pluck('name')->all()
            : [];
        $rewardProducts = collect($event->rewardProducts())->pluck('name')->all();
        $customer       = Auth::guard('customer')->user();

        return Inertia::render('PublicPromoPage', [
            'promo' => [
                'name'               => $event->name,
                'slug'               => $event->slug,
                'type'               => $event->type,
                'description'        => $event->description,
                'terms'              => $event->terms,
                'accent_color'       => $event->accent_color,
                'stamp_icon_url'     => $event->stampIconUrl(),
                'status'             => $event->status(),
                'starts_at'          => $event->starts_at->setTimezone($tz)->format('M d, Y'),
                'ends_at'            => $event->ends_at->setTimezone($tz)->format('M d, Y'),
                'ends_at_iso'        => $event->ends_at->toIso8601String(),
                'starts_at_iso'      => $event->starts_at->toIso8601String(),
                'claim_deadline'     => $event->claimDeadline()->setTimezone($tz)->format('M d, Y'),
                'stamps_required'    => $event->stamps_required,
                'reward_description' => $event->reward_description,
                'max_stamps_per_order' => $event->max_stamps_per_order,
                'categories'         => $categories,
                'reward_products'    => $rewardProducts,
                'reward_cash'        => $event->reward_cash_amount !== null ? (float) $event->reward_cash_amount : null,
                'coverage'           => $this->coverage($event, $peso),
            ],
            'mechanics' => $this->mechanics($event, $categories, $rewardProducts, $peso, $tz),
            'faqs'      => $this->faqs($event, $peso),
            'customer'  => $customer ? ['name' => $customer->name] : null,
        ]);
    }

    /** How much of the reward the promo pays for, in plain words. */
    private function coverage(PromoEvent $e, callable $peso): string
    {
        $pct = (int) ($e->reward_discount_percent ?? 100);
        if ($e->reward_discount_cap !== null) {
            return $pct === 100
                ? 'Free up to '.$peso($e->reward_discount_cap).' — anything above that is paid at the counter.'
                : "{$pct}% off, up to ".$peso($e->reward_discount_cap).'.';
        }

        return $pct === 100 ? 'Completely free.' : "{$pct}% off.";
    }

    /**
     * The rules, generated from the setup. Each has an icon key for the page.
     *
     * @return array<int, array{icon:string, title:string, text:string}>
     */
    private function mechanics(PromoEvent $e, array $categories, array $rewardProducts, callable $peso, string $tz): array
    {
        $rules = [[
            'icon'  => 'calendar',
            'title' => 'Promo period',
            'text'  => "Runs from {$e->starts_at->setTimezone($tz)->format('M d, Y')} to {$e->ends_at->setTimezone($tz)->format('M d, Y')}.",
        ]];

        if (! $e->isStampCard()) {
            if ($e->description) {
                $rules[] = ['icon' => 'info', 'title' => 'What you get', 'text' => $e->description];
            }
            $rules[] = ['icon' => 'user', 'title' => 'Join for free', 'text' => 'Create a free customer account to see this and future promos on your phone.'];

            return $rules;
        }

        $rules[] = [
            'icon'  => 'user',
            'title' => 'Free customer account',
            'text'  => 'You need a free account to collect stamps. Sign up with your name, email and a password — it takes a minute.',
        ];
        $rules[] = [
            'icon'  => 'coffee',
            'title' => '1 item = 1 stamp',
            'text'  => $categories
                ? 'Every '.implode(', ', $categories).' item on a paid receipt earns 1 stamp (2 lattes = 2 stamps). Other items don\'t count.'
                : 'Every item on a paid receipt earns 1 stamp — 2 lattes and a cake = 3 stamps.',
        ];
        if ($e->max_stamps_per_order) {
            $rules[] = ['icon' => 'limit', 'title' => 'Stamps per receipt', 'text' => "Up to {$e->max_stamps_per_order} stamps per receipt."];
        }
        $rules[] = [
            'icon'  => 'qr',
            'title' => 'Scan your receipt',
            'text'  => 'Scan the QR code printed on your receipt, then log in and tap "Claim". Your stamps are added right away.',
        ];
        $rules[] = [
            'icon'  => 'shield',
            'title' => 'One claim per receipt',
            'text'  => 'Each receipt can be claimed once, by one account. Unpaid or cancelled orders don\'t earn stamps.',
        ];
        $rules[] = [
            'icon'  => 'clock',
            'title' => 'Claim deadline',
            'text'  => 'Receipts from the promo period can be claimed until '.$e->claimDeadline()->setTimezone($tz)->format('M d, Y').'.',
        ];

        $reward = $e->reward_description ?: 'a reward';
        $extra  = [];
        if ($rewardProducts) {
            $extra[] = 'Usually: '.implode(', ', $rewardProducts).'.';
        }
        if ($e->reward_cash_amount) {
            $extra[] = 'May include '.$peso($e->reward_cash_amount).' cash.';
        }
        $rules[] = [
            'icon'  => 'gift',
            'title' => "{$e->stamps_required} stamps = {$reward}",
            'text'  => trim('Fill a card with '.$e->stamps_required.' stamps to unlock your reward. '.$this->coverage($e, $peso).' '.implode(' ', $extra)),
        ];
        $rules[] = [
            'icon'  => 'layers',
            'title' => 'Extra stamps carry over',
            'text'  => 'Stamps beyond a full card start your next card, so nothing is wasted. Collect as many cards as you like.',
        ];
        $rules[] = [
            'icon'  => 'scan',
            'title' => 'Show your reward QR',
            'text'  => 'When a card is full, a reward QR appears on your stamp card. Show it to the cashier — each QR works once.',
        ];

        return $rules;
    }

    /** @return array<int, array{q:string, a:string}> */
    private function faqs(PromoEvent $e, callable $peso): array
    {
        $faqs = [
            ['q' => 'Is it free to join?', 'a' => 'Yes. A customer account is free — you only need a name, email and password.'],
        ];
        if (! $e->isStampCard()) {
            return $faqs;
        }

        return array_merge($faqs, [
            ['q' => 'I lost my receipt. Can I still get stamps?', 'a' => 'Stamps come from the QR on the receipt, so keep it until you\'ve claimed. Ask the cashier if you need help.'],
            ['q' => 'Can a friend claim my receipt?', 'a' => 'Each receipt can be claimed once, by one account — whoever claims it first gets the stamps.'],
            ['q' => 'Where do I see my stamps?', 'a' => 'Log in and open "My promo cards" from the menu. Your stamps, rewards and history are there.'],
            ['q' => 'What happens to extra stamps?', 'a' => 'They start your next card automatically.'],
            ['q' => 'How do I get my reward?', 'a' => 'When your card is full, show the reward QR on your stamp card to the cashier. Reward: '.($e->reward_description ?: 'as posted').' — '.lcfirst(rtrim($this->coverage($e, $peso), '.')).'.'],
        ]);
    }
}
