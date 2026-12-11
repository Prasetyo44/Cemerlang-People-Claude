<?php

namespace Database\Seeders;

use App\Enums\ApproverType;
use App\Enums\AttendanceMode;
use App\Enums\BiodataStatus;
use App\Enums\EmploymentType;
use App\Enums\OvertimePayMethod;
use App\Enums\PositionLevel;
use App\Enums\RequestKind;
use App\Models\ApprovalRule;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeBiodata;
use App\Models\EmployeePayrollProfile;
use App\Models\LeaveBalance;
use App\Models\OvertimeType;
use App\Models\Position;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Data contoh untuk uji coba lokal/staging. Semua akun memakai kata sandi "password". Jangan dijalankan di production.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $branch = Branch::query()->firstOrCreate(['code' => 'TGR'], [
            'name' => 'Kantor Pusat Tangerang', 'latitude' => -6.1783, 'longitude' => 106.6319, 'radius_m' => 150,
        ]);

        $shift = Shift::query()->firstOrCreate(['name' => 'Shift Pagi'], [
            'start_time' => '08:00', 'end_time' => '17:00', 'break_minutes' => 60, 'late_tolerance_minutes' => 5, 'work_days' => [1, 2, 3, 4, 5],
        ]);
        Shift::query()->firstOrCreate(['name' => 'Shift Siang'], [
            'start_time' => '14:00', 'end_time' => '22:00', 'break_minutes' => 30, 'late_tolerance_minutes' => 5, 'work_days' => [1, 2, 3, 4, 5],
        ]);
        Shift::query()->firstOrCreate(['name' => 'Shift Malam'], [
            'start_time' => '20:00', 'end_time' => '05:00', 'break_minutes' => 60, 'late_tolerance_minutes' => 5, 'work_days' => [1, 2, 3, 4, 5, 6],
        ]);

        $department = fn (string $code, string $name, ?Department $parent = null): Department => Department::query()
            ->firstOrCreate(['code' => $code], ['name' => $name, 'parent_id' => $parent?->id]);

        $direksi = $department('DIR', 'Direksi');
        $hrd = $department('HRD', 'HRD');
        $tinta = $department('TNT', 'Tinta');
        $qcTinta = $department('QCT', 'QC Tinta', $tinta);
        $sales = $department('SLS', 'Sales Retail');
        $salesIndustry = $department('SLI', 'Sales Industri');
        Department::query()->whereIn('id', [$sales->id, $salesIndustry->id])->update(['is_sales_team' => true]);
        $finance = $department('FIN', 'Finance');
        $maintenance = $department('MNT', 'Maintenance');
        $paintTechnicians = $department('TKC', 'Teknisi Cat');
        $inkTechnicians = $department('TKT', 'Teknisi Tinta', $tinta);

        $position = fn (string $name, PositionLevel $level): Position => Position::query()->firstOrCreate(['name' => $name], ['level' => $level]);
        // Contoh jabatan di bawah Kepala yang diizinkan mengajukan purchase dan membuat SPL lembur (diatur HRD di menu Jabatan).
        $position('Staff QC', PositionLevel::Staff)->update(['can_request_purchase' => true, 'can_submit_overtime' => true]);

        $people = [
            ['DEMO001', 'Budi Santoso', $direksi, $position('President Director', PositionLevel::PresidentDirector), null, [User::ROLE_DIRECTOR]],
            ['DEMO002', 'Sri Wahyuni', $direksi, $position('General Manager', PositionLevel::GeneralManager), 'DEMO001', [User::ROLE_DIRECTOR]],
            ['DEMO003', 'Andi Pratama', $tinta, $position('Manager Tinta', PositionLevel::Manager), 'DEMO002', []],
            ['DEMO004', 'Rina Kartika', $qcTinta, $position('Kepala QC Tinta', PositionLevel::Kepala), 'DEMO003', []],
            ['DEMO005', 'Joko Susilo', $qcTinta, $position('Staff QC', PositionLevel::Staff), 'DEMO004', []],
            ['DEMO006', 'Dewi Lestari', $hrd, $position('Kepala HRD', PositionLevel::Kepala), 'DEMO002', [User::ROLE_HRD]],
            ['DEMO007', 'Fajar Nugroho', $hrd, $position('Staff HRD', PositionLevel::Staff), 'DEMO006', [User::ROLE_HRD]],
            ['DEMO008', 'Agus Salim', $sales, $position('Sales Retail', PositionLevel::Staff), 'DEMO003', []],
            ['DEMO009', 'Maya Puspita', $finance, $position('Staff Finance', PositionLevel::Staff), 'DEMO002', [User::ROLE_FINANCE]],
            ['DEMO010', 'Hendra Wijaya', $maintenance, $position('Teknisi Maintenance', PositionLevel::Staff), 'DEMO002', [User::ROLE_MAINTENANCE]],
            ['DEMO011', 'Rudi Hartono', $salesIndustry, $position('Kepala Sales Industri', PositionLevel::Kepala), 'DEMO002', []],
            ['DEMO012', 'Lina Marlina', $salesIndustry, $position('Sales Industri', PositionLevel::Staff), 'DEMO011', []],
            ['DEMO015', 'Bayu Saputra', $paintTechnicians, $position('Teknisi Cat', PositionLevel::Staff), 'DEMO003', []],
            ['DEMO016', 'Yusuf Hidayat', $inkTechnicians, $position('Teknisi Tinta', PositionLevel::Staff), 'DEMO003', []],
        ];

        foreach ($people as [$nik, $name, $dept, $pos, $supervisorNik, $roles]) {
            $email = strtolower(strtok($name, ' ')).'@demo.cemerlang.test';
            $user = User::query()->firstOrCreate(['email' => $email], ['name' => $name, 'password' => 'password']);
            $user->syncRoles([User::ROLE_EMPLOYEE, ...$roles]);

            $employee = Employee::query()->updateOrCreate(['nik' => $nik], [
                'user_id' => $user->id,
                'name' => $name,
                'email' => $email,
                'branch_id' => $branch->id,
                'department_id' => $dept->id,
                'position_id' => $pos->id,
                'supervisor_id' => $supervisorNik ? Employee::query()->where('nik', $supervisorNik)->value('id') : null,
                'shift_id' => $shift->id,
                // Bayu (teknisi cat) contoh mode "Mesin + GPS": absen di mesin, GPS aplikasi bila mesin bermasalah.
                'attendance_mode' => match (true) {
                    in_array($nik, ['DEMO008', 'DEMO012', 'DEMO016'], true) => AttendanceMode::Field,
                    $nik === 'DEMO015' => AttendanceMode::MachineAndGps,
                    default => AttendanceMode::Machine,
                },
                'machine_pin' => (string) (int) substr($nik, 4),
                'join_date' => '2020-01-06',
                // Contoh untuk menu dokumen & kontrak: Agus dan Hendra karyawan kontrak, salah satunya segera habis.
                ...match ($nik) {
                    'DEMO008' => ['employment_type' => EmploymentType::Contract, 'contract_end_date' => now()->addDays(25)->toDateString()],
                    'DEMO010' => ['employment_type' => EmploymentType::Contract, 'contract_end_date' => now()->addMonths(8)->toDateString()],
                    default => [],
                },
            ]);

            LeaveBalance::query()->firstOrCreate(['employee_id' => $employee->id, 'year' => now()->year], ['entitled_days' => 12]);

            EmployeePayrollProfile::query()->firstOrCreate(['employee_id' => $employee->id], [
                'base_salary' => 5_500_000 + 500_000 * (9 - (int) substr($nik, 4)),
                'fixed_allowance' => 500_000,
                'overtime_hourly_rate' => 35_000,
                'bpjs_health' => true,
                'bpjs_employment' => true,
                'bpjs_pension' => true,
                'bank_account_number' => '00000000'.substr($nik, 5),
                'bank_account_name' => $name,
            ]);
        }

        // Karyawan yang belum punya akun, untuk mencoba menu Daftar (web dan HP) memakai NIK-nya.
        foreach ([['DEMO013', 'Rizky Ramadhan', $tinta, 'Operator Produksi Tinta'], ['DEMO014', 'Putri Ayu', $qcTinta, 'Staff QC']] as [$nik, $name, $dept, $positionName]) {
            $employee = Employee::query()->updateOrCreate(['nik' => $nik], [
                'name' => $name, 'branch_id' => $branch->id, 'department_id' => $dept->id, 'position_id' => $position($positionName, PositionLevel::Staff)->id,
                'supervisor_id' => Employee::query()->where('nik', 'DEMO004')->value('id'), 'shift_id' => $shift->id,
                'attendance_mode' => AttendanceMode::Machine, 'machine_pin' => (string) (int) substr($nik, 4), 'join_date' => now()->subMonth()->toDateString(),
            ]);
            LeaveBalance::query()->firstOrCreate(['employee_id' => $employee->id, 'year' => now()->year], ['entitled_days' => 12]);
        }

        // Karyawan Harian Lepas (HL): upah per hari masuk, dibayar mingguan Kamis–Rabu (menu Payroll > Rekap Harian Lepas).
        // Ujang punya data gaji lengkap, Asep upahnya kosong (memakai tarif bawaan Rp150.000), Wawan belum punya data gaji sama sekali.
        $helper = $position('Helper Produksi', PositionLevel::Staff);
        foreach ([['DEMO017', 'Ujang Suherman', 150_000, 20_000], ['DEMO018', 'Asep Saepudin', 0, 0], ['DEMO019', 'Wawan Setiawan', null, null]] as [$nik, $name, $wage, $overtimeRate]) {
            $email = strtolower(strtok($name, ' ')).'@demo.cemerlang.test';
            $user = User::query()->firstOrCreate(['email' => $email], ['name' => $name, 'password' => 'password']);
            $user->syncRoles([User::ROLE_EMPLOYEE]);
            $employee = Employee::query()->updateOrCreate(['nik' => $nik], [
                'user_id' => $user->id, 'name' => $name, 'email' => $email, 'branch_id' => $branch->id, 'department_id' => $tinta->id, 'position_id' => $helper->id,
                'supervisor_id' => Employee::query()->where('nik', 'DEMO003')->value('id'), 'shift_id' => $shift->id, 'employment_type' => EmploymentType::DailyWorker,
                'attendance_mode' => AttendanceMode::Machine, 'machine_pin' => (string) (int) substr($nik, 4), 'join_date' => now()->subMonths(4)->toDateString(),
            ]);

            if ($wage !== null) {
                EmployeePayrollProfile::query()->firstOrCreate(['employee_id' => $employee->id], [
                    'daily_wage' => $wage, 'overtime_hourly_rate' => $overtimeRate, 'bank_account_number' => '00000000'.substr($nik, 5), 'bank_account_name' => $name,
                ]);
            }
        }

        // Contoh biodata menunggu verifikasi HRD (menu Karyawan > Biodata & Pendaftaran).
        EmployeeBiodata::query()->firstOrCreate(['employee_id' => Employee::query()->where('nik', 'DEMO005')->value('id')], [
            'status' => BiodataStatus::Submitted, 'submitted_at' => now()->subHours(3), 'ktp_number' => '3603011508940003', 'birth_place' => 'Tangerang',
            'religion' => 'islam', 'marital_status' => 'menikah', 'children_count' => 1, 'blood_type' => 'B', 'last_education' => 'sma',
            'ktp_address' => 'Jl. Raya Serang Km 10, Cikupa, Tangerang', 'domicile_address' => 'Jl. Raya Serang Km 10, Cikupa, Tangerang',
            'emergency_name' => 'Wulan Sari', 'emergency_relation' => 'Istri', 'emergency_phone' => '081277778888',
            'bank_account_number' => '0000000005', 'bank_account_name' => 'Joko Susilo',
        ]);

        $admin = User::query()->firstOrCreate(['email' => 'it@demo.cemerlang.test'], ['name' => 'Tim IT', 'password' => 'password']);
        $admin->syncRoles([User::ROLE_SUPER_ADMIN]);

        $hrdRule = ApprovalRule::query()->firstOrCreate(
            ['request_kind' => RequestKind::Leave, 'department_id' => $hrd->id],
            ['name' => 'Cuti tim HRD: naik berjenjang sampai GM', 'priority' => 10],
        );

        if (! $hrdRule->steps()->exists()) {
            $hrdRule->steps()->create([
                'sort_order' => 1,
                'label' => 'Atasan HRD',
                'approver_type' => ApproverType::SupervisorChainToLevel,
                'position_level' => PositionLevel::GeneralManager,
            ]);
        }

        // Contoh cara hitung jenis lembur (angka contoh, HRD menyesuaikan di menu Jenis Lembur).
        OvertimeType::query()->where('name', 'Lembur Cuci Jerigen')->update(['pay_method' => OvertimePayMethod::PerUnit, 'rate' => 1_000, 'unit_label' => 'jerigen', 'description' => 'Contoh: Rp1.000 per jerigen yang selesai dicuci.']);
        OvertimeType::query()->where('name', 'Lembur Spray')->update(['pay_method' => OvertimePayMethod::FixedHourly, 'rate' => 25_000, 'description' => 'Contoh: Rp25.000 per jam, dikali pengali hari.']);

        foreach (['payroll.bca_debit_account' => '1234567890', 'payroll.bca_corporate_id' => 'DEMOCORP01', 'payroll.bca_company_code' => 'DEMO1'] as $key => $value) {
            Setting::query()->firstOrCreate(['key' => $key], ['value' => $value]);
        }

        // Departemen lain sesuai struktur organisasi perusahaan (SO-TGR Rev 04). Teknisi Cat masuk divisi Cat.
        $this->call(OrganizationStructureSeeder::class);
        $paintTechnicians->update(['parent_id' => Department::query()->where('code', 'CAT')->value('id')]);

        $this->call(DemoActivitySeeder::class);
    }
}
