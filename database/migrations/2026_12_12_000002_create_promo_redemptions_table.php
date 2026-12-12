<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A reward handed over by the cashier after scanning the customer's stamp-card QR.
 * card_number is the customer's Nth completed card for the event; the unique key
 * makes it impossible to give the same reward twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promo_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promo_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('redeemed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('card_number');
            $table->unsignedSmallInteger('stamps_used');
            $table->string('reward_description')->nullable(); // what was given, as worded at the time
            $table->timestamp('redeemed_at');
            $table->timestamps();

            $table->unique(['promo_event_id', 'customer_id', 'card_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promo_redemptions');
    }
};
