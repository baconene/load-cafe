<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a stamp-card reward actually was.
 *
 * promo_events:            default reward products / cash, pre-filled for the cashier
 * promo_redemptions:       cash given (logged as an expense) + link to that expense
 * promo_redemption_items:  products given, with name and price as they were at the time
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promo_events', function (Blueprint $table) {
            $table->json('reward_product_ids')->nullable()->after('reward_description');
            $table->decimal('reward_cash_amount', 10, 2)->nullable()->after('reward_product_ids');
        });

        Schema::table('promo_redemptions', function (Blueprint $table) {
            $table->decimal('cash_amount', 10, 2)->default(0)->after('reward_description');
            $table->foreignId('financial_transaction_id')->nullable()->after('cash_amount')
                ->constrained('financial_transactions')->nullOnDelete();
            $table->string('notes', 255)->nullable()->after('financial_transaction_id');
        });

        Schema::create('promo_redemption_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promo_redemption_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name');
            $table->unsignedSmallInteger('quantity');
            $table->decimal('unit_price', 10, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promo_redemption_items');

        Schema::table('promo_redemptions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('financial_transaction_id');
            $table->dropColumn(['cash_amount', 'notes']);
        });

        Schema::table('promo_events', function (Blueprint $table) {
            $table->dropColumn(['reward_product_ids', 'reward_cash_amount']);
        });
    }
};
