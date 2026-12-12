<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fallback for the reward QR link (/promos/redeem/…).
 *
 * Only signed-in cashiers/admins may open it. Anyone else who scans it — a
 * guest, a customer, other staff — is sent to the homepage with a short note
 * instead of a login screen or an error page.
 *
 * The link is remembered, so a cashier who then logs in from the homepage
 * ("Log in") is taken straight back to the reward.
 */
class StaffOnlyQrLink
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('web');

        if ($user && $user->hasAnyRole(['cashier', 'admin'])) {
            return $next($request);
        }

        if (! $user) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return redirect()->route('home')->with('notice', [
            'title'   => 'This QR is for our staff',
            'message' => 'Reward QR codes are scanned by the cashier at the counter. Show it to them to claim your reward.',
        ]);
    }
}
