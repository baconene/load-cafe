<?php

namespace App\Http\Middleware;

use App\Support\Brand;
use App\Support\SystemClock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        // Staff user only (web guard). Customer pages sign in on the 'customer' guard.
        $user = $request->user('web');

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'brandName' => Brand::name(),
            'auth' => [
                'user' => $user,
                'roles' => $user ? $user->getRoleNames() : [],
                'permissions' => $user ? $user->getAllPermissions()->pluck('name') : [],
            ],
            // Signed-in café guest (Promo & Events), if any — separate from staff `auth`.
            'customerAuth' => ($customer = $request->user('customer')) ? ['name' => $customer->name] : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'logoUrl' => Storage::disk('public')->exists('logo/current.png')
                ? Storage::disk('public')->url('logo/current.png')
                : null,
            'systemClock' => [
                'active' => SystemClock::isActive(),
                'label'  => SystemClock::isActive() ? SystemClock::status()['label'] : null,
            ],
        ];
    }
}
