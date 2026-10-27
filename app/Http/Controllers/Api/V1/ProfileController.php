<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\EmployeeResource;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function show(Request $request): EmployeeResource
    {
        return new EmployeeResource($request->user()->employee->load(['branch', 'department', 'position', 'supervisor', 'shift', 'leaveBalances']));
    }
}
