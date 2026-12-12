<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promo_events', function (Blueprint $table) {
            // Custom image pressed into each filled stamp on the customer card.
            $table->string('stamp_icon_path')->nullable()->after('accent_color');
        });
    }

    public function down(): void
    {
        Schema::table('promo_events', function (Blueprint $table) {
            $table->dropColumn('stamp_icon_path');
        });
    }
};
