<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\FeatureSwitch;
use App\Services\MenuAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menolak rute milik fitur yang dimatikan Tim IT (Fitur Aktif) atau yang dimatikan untuk peran/jabatan user (Menu per Peran).
 * Aplikasi HP menerima 403 dengan kode "feature_disabled"; halaman umum (tanpa login) dijawab 404.
 */
class EnsureFeatureEnabled
{
    /**
     * Nama middleware untuk satu fitur, misalnya EnsureFeatureEnabled::for('purchase').
     */
    public static function for(string $feature): string
    {
        return self::class.':'.$feature;
    }

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        /** @var User|null $user */
        $user = $request->user();
        $switchedOn = FeatureSwitch::isEnabled($feature);

        if ($switchedOn && ($user === null || MenuAccess::allows($user, $feature))) {
            return $next($request);
        }

        if (! $request->is('api/*') && ! $request->expectsJson()) {
            abort($user === null ? 404 : 403);
        }

        return response()->json([
            'message' => $switchedOn
                ? 'Menu '.FeatureSwitch::label($feature).' tidak tersedia untuk akun Anda.'
                : 'Fitur '.FeatureSwitch::label($feature).' sedang dinonaktifkan oleh Tim IT.',
            'code' => 'feature_disabled',
            'feature' => $feature,
        ], 403);
    }
}
