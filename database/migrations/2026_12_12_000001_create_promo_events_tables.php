<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Promo & Events.
 *
 * customers     — guest accounts (separate from staff users, own auth guard)
 * promo_events  — a promo or event that runs for a period (stamp card, discount, announcement)
 * promo_claims  — one row per receipt (order) claimed for an event; UNIQUE(event, order)
 *                 so the same receipt can never be claimed twice for the same event
 * promo_stamps  — one row per stamp earned (1 item unit = 1 stamp), pointing back to the
 *                 exact order item that produced it; UNIQUE(event, order_item, unit_no)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone', 32)->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('promo_events', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('type', 32)->default('stamp_card'); // stamp_card | discount | event
            $table->text('description')->nullable();
            $table->text('terms')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            // Days after ends_at that receipts from the promo period can still be claimed.
            $table->unsignedSmallInteger('claim_grace_days')->default(0);
            // Stamp card settings (only used when type = stamp_card)
            $table->unsignedSmallInteger('stamps_required')->nullable();
            $table->string('reward_description')->nullable();
            $table->json('eligible_category_ids')->nullable(); // null = every item counts
            $table->unsignedSmallInteger('max_stamps_per_order')->nullable(); // null = no cap
            $table->string('accent_color', 16)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'starts_at', 'ends_at']);
        });

        Schema::create('promo_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promo_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('stamps_count');
            $table->timestamp('claimed_at');
            $table->timestamps();

            $table->unique(['promo_event_id', 'order_id']);
            $table->index(['customer_id', 'promo_event_id']);
        });

        Schema::create('promo_stamps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promo_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('promo_claim_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('unit_no'); // 1..quantity of the order item
            $table->timestamps();

            $table->unique(['promo_event_id', 'order_item_id', 'unit_no']);
            $table->index(['customer_id', 'promo_event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promo_stamps');
        Schema::dropIfExists('promo_claims');
        Schema::dropIfExists('promo_events');
        Schema::dropIfExists('customers');
    }
};
