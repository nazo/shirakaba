<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Auth::viaRequest('fixture-token', function (Request $request): ?User {
            [$tenant, $admin] = match ($request->bearerToken()) {
                'alpha' => [1, false],
                'beta' => [2, false],
                'root' => [1, true],
                default => [null, false],
            };

            return $tenant === null ? null : new User()->forceFill(['id' => $tenant, 'admin' => $admin]);
        });
    }
}
