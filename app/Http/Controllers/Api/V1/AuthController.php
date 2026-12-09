<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\LoginRequest;
use App\Http\Resources\EmployeeResource;
use App\Models\Setting;
use App\Models\User;
use App\Services\EmployeeBiodataService;
use App\Services\FeatureSwitch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class AuthController extends Controller
{
    /**
     * Login aplikasi Android dengan email, NIK, atau kode petugas security. HP pertama yang login akan terikat ke akun.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $throttleKey = 'login:'.strtolower($request->string('login')).'|'.$request->ip();
        $ipThrottleKey = 'login-ip:'.$request->ip();

        // Batas per IP (Pengaturan Umum) mencegah orang menebak kata sandi banyak akun sekaligus; login yang berhasil tidak dihitung.
        foreach ([$throttleKey => 5, $ipThrottleKey => (int) Setting::get('auth.max_failed_logins_per_ip')] as $key => $maxAttempts) {
            if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
                return response()->json(['message' => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.'], 429);
            }
        }

        $login = $request->string('login')->trim()->toString();
        $user = User::query()
            ->where('email', $login)
            ->orWhereHas('employee', fn ($query) => $query->where('nik', $login))
            ->orWhereHas('securityGuard', fn ($query) => $query->where('guard_code', $login))
            ->first();

        if ($user === null || ! Hash::check($request->string('password'), $user->password)) {
            RateLimiter::hit($throttleKey, 300);
            RateLimiter::hit($ipThrottleKey, 900);

            return response()->json(['message' => 'Email/NIK atau kata sandi salah.'], 422);
        }

        $isGuard = $user->employee === null && $user->isSecurityGuard() && $user->securityGuard?->is_active === true;

        if (! $user->is_active || (! $isGuard && ($user->employee === null || ! $user->employee->is_active))) {
            return response()->json(['message' => 'Akun tidak aktif atau belum terhubung ke data karyawan. Hubungi HRD.'], 403);
        }

        if ($isGuard && ! FeatureSwitch::isEnabled('security')) {
            return response()->json(['message' => 'Fitur Security sedang dinonaktifkan oleh Tim IT.', 'code' => 'feature_disabled'], 403);
        }

        $device = $user->device;

        if ($device !== null && ! hash_equals($device->device_id, $request->string('device_id')->toString())) {
            return response()->json(['message' => 'Akun ini sudah terikat ke HP lain ('.($device->device_name ?? 'tidak dikenal').'). Minta HRD/IT mereset perangkat.'], 403);
        }

        RateLimiter::clear($throttleKey);

        return $this->issueToken($user, $request, $isGuard);
    }

    /**
     * Daftar akun mandiri dari HP dengan NIK dari HRD. Akun langsung masuk, tetapi menu karyawan terkunci sampai biodata diverifikasi HRD.
     */
    public function register(Request $request, EmployeeBiodataService $service): JsonResponse
    {
        $data = $request->validate([
            ...EmployeeBiodataService::registrationRules(),
            'device_id' => ['required', 'string', 'max:191'],
            'device_name' => ['nullable', 'string', 'max:191'],
            'app_version' => ['nullable', 'string', 'max:20'],
        ], [], ['nik' => 'NIK', 'phone' => 'no. HP', 'password' => 'kata sandi']);

        $user = $service->register($data);

        return $this->issueToken($user, $request, false, 201);
    }

    private function issueToken(User $user, Request $request, bool $isGuard, int $status = 200): JsonResponse
    {
        $user->device()->updateOrCreate([], [
            'device_id' => $request->string('device_id')->toString(),
            'device_name' => $request->input('device_name'),
            'app_version' => $request->input('app_version'),
            'last_used_at' => now(),
        ]);

        $user->tokens()->delete();
        $token = $user->createToken('android', ['*'], now()->addDays((int) Setting::get('auth.mobile_token_days')))->plainTextToken;

        return response()->json([
            'token' => $token,
            'employee' => $isGuard ? null : new EmployeeResource($user->employee->load(['branch', 'department', 'position', 'supervisor', 'shift', 'leaveBalances', 'biodata'])),
            'guard' => $isGuard ? ProfileController::guardProfile($user->securityGuard) : null,
        ], $status);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();
        $request->user()->device?->update(['fcm_token' => null]);

        return response()->json(['message' => 'Berhasil keluar.']);
    }
}
