<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menu karyawan (absen, cuti, slip gaji, dll.) di aplikasi HP. Akun petugas security pihak ketiga tidak punya data karyawan.
 */
class EnsureEmployeeAccount
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->employee === null) {
            return response()->json(['message' => 'Menu ini khusus karyawan.'], 403);
        }

        return $next($request);
    }
}
