<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Akun yang wajib verifikasi 2 langkah (Tim IT, Direksi, Finance; diatur di Pengaturan Umum) hanya bisa membuka halaman Profil
 * sampai verifikasi 2 langkah diaktifkan. Kode diminta setiap login di web.
 */
class RequireTwoFactorSetup
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null || $user->hasTwoFactor() || ! $user->requiresTwoFactor()) {
            return $next($request);
        }

        if ($request->routeIs('filament.admin.auth.*') || $request->is('livewire*')) {
            return $next($request);
        }

        Notification::make()
            ->title('Aktifkan verifikasi 2 langkah dulu')
            ->body('Akun Anda bisa melihat data penting. Di bagian "Verifikasi 2 langkah", tekan Aktifkan lalu pindai kode QR dengan Google Authenticator atau Microsoft Authenticator di HP.')
            ->warning()
            ->persistent()
            ->send();

        return redirect()->route('filament.admin.auth.profile');
    }
}
