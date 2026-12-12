<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product rewards become real orders.
 *
 * promo_events.reward_discount_percent  how much of the reward order the promo covers (100 = free)
 * promo_events.reward_discount_cap      optional peso cap on that discount
 * promo_redemptions.order_id            the order created for the reward
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promo_events', function (Blueprint $table) {
            $table->unsignedTinyInteger('reward_discount_percent')->default(100)->after('reward_cash_amount');
            $table->decimal('reward_discount_cap', 10, 2)->nullable()->after('reward_discount_percent');
        });

        Schema::table('promo_redemptions', function (Blueprint $table) {
            $table->foreignId('order_id')->nullable()->after('financial_transaction_id')
                ->constrained('orders')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('promo_redemptions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('order_id');
        });

        Schema::table('promo_events', function (Blueprint $table) {
            $table->dropColumn(['reward_discount_percent', 'reward_discount_cap']);
        });
    }
};
