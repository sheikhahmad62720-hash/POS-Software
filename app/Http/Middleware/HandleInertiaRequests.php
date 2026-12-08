<?php

namespace App\Http\Middleware;

use App\Models\Product;
use App\Services\SettingService;
use Illuminate\Http\Request;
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
        $user = $request->user();
        $user?->loadMissing('role');

        return [
            ...parent::share($request),
            'appName' => config('app.name', 'Shop 365'),
            'auth' => fn () => $user ? [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'role' => $user->role ? ['name' => $user->role->name, 'slug' => $user->role->slug] : null,
                    'permissions' => $user->effectivePermissions()->values()->all(),
                ],
            ] : null,
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'info' => $request->session()->get('info'),
            ],
            'settings' => fn () => app(SettingService::class)->shared(),
            'notifications' => fn () => $this->notifications($request),
        ];
    }

    /**
     * Lightweight operational alerts for the top bar. Only loaded for users who
     * are allowed to see inventory data.
     */
    private function notifications(Request $request): array
    {
        $user = $request->user();

        if (! $user || $user->isSuperAdmin() === false && ! $user->hasPermission('inventory.view')) {
            return [];
        }

        $expiryDays = (int) app(SettingService::class)->get('inventory.expiry_alert_days', 30);

        return [
            'low_stock' => Product::query()->active()->lowStock()->count(),
            'out_of_stock' => Product::query()->active()->outOfStock()->count(),
            'expiring' => Product::query()->active()
                ->whereNotNull('expiry_date')
                ->whereDate('expiry_date', '>=', now()->toDateString())
                ->whereDate('expiry_date', '<=', now()->addDays($expiryDays)->toDateString())
                ->count(),
        ];
    }
}
