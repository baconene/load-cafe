<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 7-character stamp code (uppercase letters + digits) on every order, for customers who have no printed receipt:
 * the cashier reads it out and the customer types it into "My promo cards".
 * Recent orders (since the earliest stamp-card promo began) get one too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->char('claim_code', 7)->nullable()->unique()->after('public_token');
        });

        $since = DB::table('promo_events')->where('type', 'stamp_card')->min('starts_at');
        if (! $since) {
            return;
        }

        $chars = \App\Models\Order::CLAIM_CODE_ALPHABET;
        $used  = [];
        DB::table('orders')->whereNull('claim_code')->where('created_at', '>=', $since)
            ->select('id')->chunkById(500, function ($orders) use (&$used, $chars) {
                foreach ($orders as $o) {
                    do {
                        $code = '';
                        for ($i = 0; $i < 7; $i++) {
                            $code .= $chars[random_int(0, strlen($chars) - 1)];
                        }
                    } while (isset($used[$code]) || DB::table('orders')->where('claim_code', $code)->exists());
                    $used[$code] = true;
                    DB::table('orders')->where('id', $o->id)->update(['claim_code' => $code]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['claim_code']);
            $table->dropColumn('claim_code');
        });
    }
};
