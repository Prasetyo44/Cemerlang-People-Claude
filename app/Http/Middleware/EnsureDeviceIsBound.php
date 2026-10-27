<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menolak permintaan dari HP selain HP yang terikat ke akun (header X-Device-Id).
 */
class EnsureDeviceIsBound
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $device = $request->user()?->device;

        if ($device === null || ! hash_equals($device->device_id, (string) $request->header('X-Device-Id'))) {
            return response()->json(['message' => 'Akun ini terikat ke HP lain. Minta HRD/IT mereset perangkat Anda.'], 403);
        }

        $device->forceFill(['last_used_at' => now()])->save();

        return $next($request);
    }
}
