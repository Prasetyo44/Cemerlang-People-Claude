<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeeBiodata;
use App\Models\User;
use App\Services\EmployeeBiodataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Biodata karyawan dari aplikasi HP. Bisa dibuka walaupun akun hasil daftar sendiri belum diverifikasi HRD.
 */
class BiodataController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json($this->payload($this->employee($request)));
    }

    public function update(Request $request, EmployeeBiodataService $service): JsonResponse
    {
        $employee = $this->employee($request);
        $data = $request->validate(EmployeeBiodataService::rules($employee->biodata?->ktpPhoto === null), [], [
            'ktp_number' => 'NIK KTP', 'ktp_photo' => 'foto KTP', 'bank_account_number' => 'no. rekening BCA',
        ]);

        $service->submit($employee, $data, $request->file('ktp_photo'), $request->user());

        return response()->json($this->payload($employee->refresh()));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Employee $employee): array
    {
        $biodata = $employee->biodata;
        $status = $employee->biodataStatus();
        $options = fn (array $items): array => collect($items)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all();

        return [
            'data' => [
                ...($biodata?->only(['ktp_number', 'birth_place', 'religion', 'marital_status', 'children_count', 'blood_type', 'last_education',
                    'ktp_address', 'domicile_address', 'emergency_name', 'emergency_relation', 'emergency_phone',
                    'bank_account_number', 'bank_account_name', 'npwp', 'bpjs_health_number', 'bpjs_employment_number']) ?? []),
                'gender' => $employee->gender,
                'birth_date' => $employee->birth_date?->toDateString(),
                'phone' => $employee->phone,
            ],
            'status' => $status->value,
            'status_label' => $status->getLabel(),
            'review_note' => $biodata?->review_note,
            'submitted_at' => $biodata?->submitted_at?->toIso8601String(),
            'editable' => $status->isEditableByEmployee(),
            'has_ktp_photo' => $biodata?->ktpPhoto !== null,
            'registration_pending' => $employee->user?->awaitsRegistrationApproval() ?? false,
            'options' => [
                'gender' => $options(EmployeeBiodata::GENDERS),
                'religion' => $options(EmployeeBiodata::RELIGIONS),
                'marital_status' => $options(EmployeeBiodata::MARITAL_STATUSES),
                'last_education' => $options(EmployeeBiodata::EDUCATIONS),
                'blood_type' => $options(EmployeeBiodata::BLOOD_TYPES),
            ],
        ];
    }

    private function employee(Request $request): Employee
    {
        /** @var User $user */
        $user = $request->user();

        return $user->employee->load('biodata.ktpPhoto');
    }
}
