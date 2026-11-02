<?php

namespace App\Http\Middleware;

use App\Filament\Pages\SecurityClock;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Petugas security pihak ketiga hanya boleh membuka halaman absen jaga, pemeriksaan keluar-masuk, dan profil akunnya.
 */
class RestrictSecurityGuardAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user?->isSecurityGuard() && ! $user->isHrd() && ! $request->routeIs('filament.admin.pages.absen-jaga', 'filament.admin.resources.keluar-masuk.*', 'filament.admin.auth.*')) {
            return redirect(SecurityClock::getUrl());
        }

        return $next($request);
    }
}
