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
            $tenant = match ($request->bearerToken()) {
                'alpha' => 1,
                'beta' => 2,
                default => null,
            };

            return $tenant === null ? null : new User()->forceFill(['id' => $tenant]);
        });
    }
}
