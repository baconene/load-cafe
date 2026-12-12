<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use App\Services\PromoStampService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Registration / login for café guests (customer guard only).
 * Staff accounts are never created or touched here.
 *
 * Both forms accept an optional `claim_token` (the receipt's public token):
 * after signing in, the receipt's stamps are claimed straight away and the
 * guest is sent back to the receipt to see the result.
 */
class CustomerAuthController extends Controller
{
    public function __construct(private PromoStampService $stamps) {}

    public function showRegister(Request $request): Response
    {
        return Inertia::render('customer/Register', [
            'claimToken' => $this->validClaimToken($request->query('claim')),
        ]);
    }

    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name'        => ['required', 'string', 'max:120'],
            'email'       => ['required', 'email', 'max:190', 'unique:customers,email'],
            'phone'       => ['nullable', 'string', 'max:32'],
            'password'    => ['required', 'confirmed', Password::min(8)],
            'claim_token' => ['nullable', 'string', 'max:64'],
        ]);

        $customer = Customer::create([
            'name'     => $data['name'],
            'email'    => strtolower($data['email']),
            'phone'    => $data['phone'] ?? null,
            'password' => $data['password'],
        ]);

        Auth::guard('customer')->login($customer, true);
        $request->session()->regenerate();

        return $this->afterAuth($request, $customer, $data['claim_token'] ?? null);
    }

    public function showLogin(Request $request): Response
    {
        return Inertia::render('customer/Login', [
            'claimToken' => $this->validClaimToken($request->query('claim')),
            'redirect'   => $this->safeRedirect($request->query('redirect')),
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email'       => ['required', 'email'],
            'password'    => ['required', 'string'],
            'remember'    => ['nullable', 'boolean'],
            'claim_token' => ['nullable', 'string', 'max:64'],
            'redirect'    => ['nullable', 'string', 'max:255'],
        ]);

        $ok = Auth::guard('customer')->attempt(
            ['email' => strtolower($data['email']), 'password' => $data['password']],
            (bool) ($data['remember'] ?? true),
        );

        if (! $ok) {
            throw ValidationException::withMessages([
                'email' => 'These details don\'t match any customer account.',
            ]);
        }

        $request->session()->regenerate();

        return $this->afterAuth($request, Auth::guard('customer')->user(), $data['claim_token'] ?? null, $data['redirect'] ?? null);
    }

    public function logout(Request $request): RedirectResponse
    {
        // Only the customer guard is signed out; a staff session on the same
        // browser (if any) is left alone.
        Auth::guard('customer')->logout();
        $request->session()->regenerateToken();

        $back = $this->safeRedirect($request->input('redirect'));

        return redirect($back ?? route('customer.login'));
    }

    private function afterAuth(Request $request, Customer $customer, ?string $claimToken, ?string $redirect = null): RedirectResponse
    {
        if ($claimToken && ($order = Order::where('public_token', $claimToken)->first())) {
            $result = $this->stamps->claimAll($customer, $order);

            return redirect()->route('public.orders.show', $order->public_token)
                ->with('promo_claim', $result);
        }

        return redirect($this->safeRedirect($redirect) ?? route('customer.dashboard'));
    }

    private function validClaimToken(mixed $token): ?string
    {
        return is_string($token) && preg_match('/^[A-Za-z0-9]{8,64}$/', $token) ? $token : null;
    }

    /** Only allow redirects back to receipts or customer pages (no open redirects). */
    private function safeRedirect(mixed $path): ?string
    {
        if (! is_string($path)) return null;

        return preg_match('#^/(customer(/[A-Za-z0-9/_-]*)?|public/orders/[A-Za-z0-9]+)$#', $path) ? $path : null;
    }
}
