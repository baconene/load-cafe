<?php

namespace App\Support;

/**
 * The code on a customer's reward QR — one per stamp card.
 *
 *   1-7-2-K3P9QX2M   = event 1, customer 7, card #2, check (HMAC of the app key)
 *
 * Each completed card has its own code, so once card #2's reward is approved
 * its QR can never be used again; card #3 gets a new one. The check makes it
 * impossible to edit the numbers to reach another card or customer.
 *
 * Scanners may hand us the bare code, or the QR link:
 *   https://…/promos/redeem/1/7?code=1-7-2-K3P9QX2M
 */
class PromoRedeemCode
{
    private const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ'; // no 0/O/1/I

    public static function make(int $eventId, int $customerId, int $cardNumber): string
    {
        return "{$eventId}-{$customerId}-{$cardNumber}-".self::check($eventId, $customerId, $cardNumber);
    }

    /** Link the QR opens (also works when scanned with a phone camera). */
    public static function url(int $eventId, int $customerId, int $cardNumber): string
    {
        return url("/promos/redeem/{$eventId}/{$customerId}").'?code='.self::make($eventId, $customerId, $cardNumber);
    }

    /**
     * @return array{0:int,1:int,2:int}|null [eventId, customerId, cardNumber] when valid
     */
    public static function parse(?string $input): ?array
    {
        $input = trim((string) $input);
        if ($input === '') {
            return null;
        }

        // A link: the code is in ?code=…, and must belong to the same customer as the path.
        if (str_contains($input, '/promos/redeem/')) {
            $path = parse_url($input, PHP_URL_PATH) ?: '';
            parse_str((string) parse_url($input, PHP_URL_QUERY), $query);
            if (empty($query['code']) || ! is_string($query['code'])) {
                return null;
            }
            $parsed = self::parse($query['code']);

            return $parsed && $path === "/promos/redeem/{$parsed[0]}/{$parsed[1]}" ? $parsed : null;
        }

        // A typed / scanned code. Forgiving about spaces and case.
        $code = strtoupper(preg_replace('/\s+/', '', $input));
        if (! preg_match('/^(\d+)-(\d+)-(\d+)-?([A-Z0-9]{8})$/', $code, $m)) {
            return null;
        }
        [$e, $c, $n] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        if ($n < 1) {
            return null;
        }

        return hash_equals(self::check($e, $c, $n), $m[4]) ? [$e, $c, $n] : null;
    }

    private static function check(int $eventId, int $customerId, int $cardNumber): string
    {
        $raw = hash_hmac('sha256', "promo-card|{$eventId}|{$customerId}|{$cardNumber}", (string) config('app.key'), true);
        $out = '';
        for ($i = 0; $i < 8; $i++) {
            $out .= self::ALPHABET[ord($raw[$i]) % 32];
        }

        return $out;
    }
}
