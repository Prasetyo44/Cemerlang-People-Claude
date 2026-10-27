<?php

namespace App\Http\Middleware;

use App\Models\AttendanceMachine;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autentikasi program penghubung mesin absensi: nomor seri di body dan kunci rahasia di header Bearer.
 */
class AuthenticateMachine
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $machine = AttendanceMachine::query()->where('serial_number', (string) $request->input('serial'))->first();

        if ($machine === null || ! $machine->acceptsApiKey((string) $request->bearerToken())) {
            return response()->json(['message' => 'Mesin tidak dikenal atau kunci salah.'], 401);
        }

        $request->attributes->set('attendance_machine', $machine);

        return $next($request);
    }
}
