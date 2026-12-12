<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;
use Laravel\Fortify\Http\Requests\LoginRequest;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * One "Log in" page for everyone (linked from the homepage menu).
 *
 *  - Staff email + password → handed to the normal staff (Fortify) login, so
 *    two-factor, lockout and the usual landing page all still apply.
 *  - Customer email + password → customer guard → customer dashboard.
 *
 * Errors are the same whichever account type the email belongs to, so the
 * form never reveals whether an email is staff or customer.
 */
class UnifiedLoginController extends Controller
{
    public function show(Request $request): Response|HttpResponse
    {
        if (Auth::guard('web')->check()) {
            return redirect()->route('dashboard');
        }
        if (Auth::guard('customer')->check()) {
            return redirect()->route('customer.dashboard');
        }

        return Inertia::render('SignIn');
    }

    public function store(Request $request): HttpResponse
    {
        $data = $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ]);

        $email = strtolower(trim($data['email']));
        $key   = 'signin|'.$email.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.',
            ]);
        }

        // Staff first: a staff member who also has a customer account lands in the staff area.
        $staff = User::where('email', $email)->first();
        if ($staff && Hash::check($data['password'], $staff->password)) {
            RateLimiter::clear($key);

            return $this->staffLogin($request, $email, (bool) ($data['remember'] ?? false));
        }

        $customer = Customer::where('email', $email)->first();
        if ($customer && Hash::check($data['password'], $customer->password)) {
            RateLimiter::clear($key);
            Auth::guard('customer')->login($customer, (bool) ($data['remember'] ?? true));
            $request->session()->regenerate();

            return redirect()->route('customer.dashboard');
        }

        RateLimiter::hit($key, 60);

        throw ValidationException::withMessages([
            'email' => 'These details don\'t match any account.',
        ]);
    }

    /** Run the regular Fortify staff login (2FA, throttling, intended URL, home page). */
    private function staffLogin(Request $request, string $email, bool $remember): HttpResponse
    {
        $request->merge(['email' => $email, 'remember' => $remember]);

        $login = LoginRequest::createFrom($request);
        $login->setContainer(app())->setRedirector(app('redirect'));
        $login->validateResolved();

        // Either the normal LoginResponse, or a redirect to the two-factor challenge.
        $response = app(AuthenticatedSessionController::class)->store($login);

        return $response instanceof Responsable ? $response->toResponse($request) : $response;
    }
}
