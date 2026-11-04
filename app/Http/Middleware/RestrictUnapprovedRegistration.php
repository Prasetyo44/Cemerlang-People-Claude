<?php

namespace App\Http\Middleware;

use App\Filament\Pages\MyBiodata;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Akun hasil daftar sendiri hanya boleh membuka Biodata Saya (dan profil/keluar) sampai HRD memverifikasi biodatanya.
 * Di aplikasi HP, menu karyawan dijawab 403 dengan kode "registration_pending".
 */
class RestrictUnapprovedRegistration
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null || ! $user->awaitsRegistrationApproval()) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'message' => 'Lengkapi biodata dan tunggu verifikasi HRD sebelum memakai menu ini.',
                'code' => 'registration_pending',
            ], 403);
        }

        if ($request->routeIs('filament.admin.pages.biodata-saya', 'filament.admin.auth.*')) {
            return $next($request);
        }

        return redirect(MyBiodata::getUrl());
    }
}
