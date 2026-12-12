<?php

namespace Database\Seeders;

use App\Models\PromoEvent;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample promo: a holiday stamp card.
 * Every coffee / item on a paid receipt = 1 stamp. 10 stamps = 1 free coffee.
 *
 *   php artisan db:seed --class=PromoEventSeeder
 */
class PromoEventSeeder extends Seeder
{
    public function run(): void
    {
        $tz = 'Asia/Manila';

        PromoEvent::updateOrCreate(
            ['slug' => 'holiday-brew-stamp-card'],
            [
                'name'                  => 'Holiday Brew Stamp Card',
                'type'                  => PromoEvent::TYPE_STAMP_CARD,
                'description'           => 'Every coffee or item you order earns 1 stamp. Collect 10 stamps and your next coffee is on us!',
                'terms'                 => "1 item on a paid receipt = 1 stamp.\n"
                    ."Scan the QR code on your receipt and log in to claim your stamps.\n"
                    ."Each receipt can only be claimed once.\n"
                    ."Receipts from Dec 1, 2026 to Jan 31, 2027 can be claimed until Feb 7, 2027.\n"
                    .'Show your completed card to the cashier to get your free coffee.',
                'starts_at'             => Carbon::parse('2026-12-01 00:00:00', $tz),
                'ends_at'               => Carbon::parse('2027-01-31 23:59:59', $tz),
                'claim_grace_days'      => 7,
                'stamps_required'       => 10,
                'reward_description'    => '1 free regular coffee of your choice',
                'eligible_category_ids' => null, // every item counts
                'max_stamps_per_order'  => null,
                'accent_color'          => '#c99258',
                'is_active'             => true,
            ],
        );
    }
}
