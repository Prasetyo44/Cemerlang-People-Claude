<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\EmployeeResource;
use App\Models\SecurityGuard;
use App\Services\MenuAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    /**
     * Profil karyawan, atau profil petugas security (data = null, guard = profil petugas).
     */
    public function show(Request $request): EmployeeResource|JsonResponse
    {
        $user = $request->user();

        if ($user->employee === null && $user->securityGuard !== null) {
            return response()->json(['data' => null, 'guard' => self::guardProfile($user->securityGuard)]);
        }

        return new EmployeeResource($user->employee->load(['branch', 'department', 'position', 'supervisor', 'shift', 'leaveBalances']));
    }

    /**
     * @return array{id: int, code: string|null, name: string, vendor: string|null, branch: string|null, features: array<string, bool>}
     */
    public static function guardProfile(SecurityGuard $guard): array
    {
        return [
            'id' => $guard->id,
            'code' => $guard->guard_code,
            'name' => $guard->name,
            'vendor' => $guard->vendor_name,
            'branch' => $guard->branch?->name,
            'features' => MenuAccess::featureMapFor($guard->user),
        ];
    }
}
