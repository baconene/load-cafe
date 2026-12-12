<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * The code on a customer's reward QR.
 *
 *   1-7-K3P9QX2M   = event 1, customer 7, check (HMAC of the app key)
 *
 * Short enough to type at the counter, and impossible to change to someone
 * else's card without the app key. Scanners may hand us:
 *   - the bare code                           "1-7-K3P9QX2M"
 *   - the QR link with ?code=…                https://…/promos/redeem/1/7?code=1-7-K3P9QX2M
 *   - an older QR link with ?signature=…      (still accepted)
 */
class PromoRedeemCode
{
    private const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ'; // no 0/O/1/I

    public static function make(int $eventId, int $customerId): string
    {
        return "{$eventId}-{$customerId}-".self::check($eventId, $customerId);
    }

    /** Link the QR opens (also works when scanned with a phone camera). */
    public static function url(int $eventId, int $customerId): string
    {
        return url("/promos/redeem/{$eventId}/{$customerId}").'?code='.self::make($eventId, $customerId);
    }

    /**
     * @return array{0:int,1:int}|null [eventId, customerId] when valid
     */
    public static function parse(?string $input): ?array
    {
        $input = trim((string) $input);
        if ($input === '') {
            return null;
        }

        // A link: take ?code=…, or check an older signed link.
        if (str_contains($input, '/promos/redeem/')) {
            $path  = parse_url($input, PHP_URL_PATH) ?: '';
            parse_str((string) parse_url($input, PHP_URL_QUERY), $query);

            if (! empty($query['code'])) {
                $parsed = self::parse((string) $query['code']);
                // The code must belong to the same card as the link
                return $parsed && $path === "/promos/redeem/{$parsed[0]}/{$parsed[1]}" ? $parsed : null;
            }

            if (! empty($query['signature']) && preg_match('#^/promos/redeem/(\d+)/(\d+)$#', $path, $m)) {
                $request = Request::create($path.'?'.http_build_query($query));

                return URL::hasValidSignature($request, false) ? [(int) $m[1], (int) $m[2]] : null;
            }

            return null;
        }

        // A typed / scanned code. Be forgiving about spaces, case and dashes.
        $code = strtoupper(preg_replace('/\s+/', '', $input));
        if (! preg_match('/^(\d+)-(\d+)-?([A-Z0-9]{8})$/', $code, $m)) {
            return null;
        }
        [$e, $c] = [(int) $m[1], (int) $m[2]];

        return hash_equals(self::check($e, $c), $m[3]) ? [$e, $c] : null;
    }

    private static function check(int $eventId, int $customerId): string
    {
        $raw = hash_hmac('sha256', "promo-redeem|{$eventId}|{$customerId}", (string) config('app.key'), true);
        $out = '';
        for ($i = 0; $i < 8; $i++) {
            $out .= self::ALPHABET[ord($raw[$i]) % 32];
        }

        return $out;
    }
}
