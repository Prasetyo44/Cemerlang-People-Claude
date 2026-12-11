<?php

namespace App\Services;

use App\Enums\PositionLevel;
use App\Models\Announcement;
use App\Models\Candidate;
use App\Models\CustomerVisit;
use App\Models\DepartmentKpi;
use App\Models\EmployeeEvaluation;
use App\Models\EmployeeExit;
use App\Models\EmployeeLoan;
use App\Models\EmployeeLoanInstallment;
use App\Models\EmployeeMovement;
use App\Models\EmployeePayrollProfile;
use App\Models\EmployeeRequest;
use App\Models\EmploymentContract;
use App\Models\GatePass;
use App\Models\GuestVisit;
use App\Models\HrLetter;
use App\Models\InventoryItem;
use App\Models\InventoryLoan;
use App\Models\JobVacancy;
use App\Models\KpiTemplate;
use App\Models\OvertimeParticipant;
use App\Models\OvertimeRequest;
use App\Models\OvertimeType;
use App\Models\PayrollAdjustment;
use App\Models\PayrollRun;
use App\Models\PerformanceReview;
use App\Models\Position;
use App\Models\PpeIssuance;
use App\Models\PurchaseRequest;
use App\Models\Reimbursement;
use App\Models\ReimbursementItem;
use App\Models\RepairTicket;
use App\Models\Review360Cycle;
use App\Models\Review360Participant;
use App\Models\Review360Rater;
use App\Models\SafetyIncident;
use App\Models\SecurityAttendance;
use App\Models\SecurityGuard;
use App\Models\SecurityHandover;
use App\Models\SecurityPostItem;
use App\Models\Setting;
use App\Models\ShiftSchedule;
use App\Models\StationeryItem;
use App\Models\StationeryRequest;
use App\Models\Suggestion;
use App\Models\SupplierVehicleCheck;
use App\Models\Survey;
use App\Models\SurveyParticipation;
use App\Models\SurveyResponse;
use App\Models\TechnicianReport;
use App\Models\Training;
use App\Models\TrainingParticipant;
use App\Models\User;

/**
 * Menu yang bisa dimatikan Tim IT per peran login dan per level jabatan, seperti pengaturan menu di aplikasi lama.
 * Menu yang dimatikan hilang dari samping dan halamannya ditolak. Hak akses bawaan tiap menu tetap berlaku.
 * Di atasnya ada saklar utama FeatureSwitch (halaman Fitur Aktif) yang mematikan fitur untuk semua peran.
 */
class MenuAccess
{
    public const SETTING_KEY = 'menu.rules';

    /**
     * @var array<string, array{label: string, models: list<class-string>}>
     */
    public const FEATURES = [
        'requests' => ['label' => 'Cuti, izin & koreksi absen', 'models' => [EmployeeRequest::class]],
        'shift_schedules' => ['label' => 'Jadwal shift bergilir', 'models' => [ShiftSchedule::class]],
        'overtime' => ['label' => 'Lembur (SPL)', 'models' => [OvertimeRequest::class, OvertimeParticipant::class, OvertimeType::class]],
        'reimbursement' => ['label' => 'Reimbursement', 'models' => [Reimbursement::class, ReimbursementItem::class]],
        'visits' => ['label' => 'Kunjungan', 'models' => [CustomerVisit::class]],
        'technician_reports' => ['label' => 'Laporan kunjungan teknisi cat & tinta', 'models' => [TechnicianReport::class]],
        'guest_visits' => ['label' => 'Customer visit (tamu) & form website', 'models' => [GuestVisit::class]],
        'announcements' => ['label' => 'Pengumuman', 'models' => [Announcement::class]],
        'reports' => ['label' => 'Laporan Excel', 'models' => []],
        'inventory' => ['label' => 'Inventaris & peminjaman', 'models' => [InventoryItem::class, InventoryLoan::class]],
        'stationery' => ['label' => 'Bon ATK', 'models' => [StationeryRequest::class, StationeryItem::class]],
        'repairs' => ['label' => 'e-Tiket perbaikan', 'models' => [RepairTicket::class]],
        'purchase' => ['label' => 'Purchase', 'models' => [PurchaseRequest::class]],
        'performance' => ['label' => 'Penilaian kinerja', 'models' => [PerformanceReview::class, KpiTemplate::class]],
        'review_360' => ['label' => 'Penilaian 360 derajat (atasan, rekan, bawahan, departemen terkait)', 'models' => [Review360Cycle::class, Review360Participant::class, Review360Rater::class]],
        'training' => ['label' => 'Pelatihan & sertifikat', 'models' => [Training::class, TrainingParticipant::class]],
        'movements' => ['label' => 'Mutasi, promosi & SK', 'models' => [EmployeeMovement::class]],
        'suggestions' => ['label' => 'Kotak saran (boleh anonim)', 'models' => [Suggestion::class]],
        'surveys' => ['label' => 'Survei anonim', 'models' => [Survey::class, SurveyResponse::class, SurveyParticipation::class]],
        'org_chart' => ['label' => 'Bagan struktur organisasi', 'models' => []],
        'evaluations' => ['label' => 'Evaluasi masa percobaan & akhir kontrak', 'models' => [EmployeeEvaluation::class]],
        'contracts' => ['label' => 'Kontrak kerja digital', 'models' => [EmploymentContract::class]],
        'department_reports' => ['label' => 'Laporan & target departemen', 'models' => [DepartmentKpi::class]],
        'exits' => ['label' => 'Karyawan keluar & pengajuan resign', 'models' => [EmployeeExit::class]],
        'recruitment' => ['label' => 'Rekrutmen', 'models' => [Candidate::class, JobVacancy::class]],
        'safety' => ['label' => 'K3: laporan kecelakaan kerja & APD', 'models' => [SafetyIncident::class, PpeIssuance::class]],
        'security' => ['label' => 'Security: petugas, absen jaga, keluar-masuk, serah terima & kendaraan supplier', 'models' => [SecurityGuard::class, SecurityAttendance::class, GatePass::class, SecurityHandover::class, SecurityPostItem::class, SupplierVehicleCheck::class]],
        'daily_workers' => ['label' => 'Rekap upah Harian Lepas (HL)', 'models' => []],
        'payroll' => ['label' => 'Penggajian & koreksi gaji', 'models' => [PayrollRun::class, PayrollAdjustment::class, EmployeePayrollProfile::class]],
        'payslips' => ['label' => 'Slip gaji saya', 'models' => []],
        'loans' => ['label' => 'Kasbon', 'models' => [EmployeeLoan::class, EmployeeLoanInstallment::class]],
        'hr_letters' => ['label' => 'Surat HR (SP, paklaring, dll.)', 'models' => [HrLetter::class]],
    ];

    /**
     * Peran yang bisa diatur. Tim IT selalu melihat semua menu agar pengaturan tidak terkunci.
     *
     * @var list<string>
     */
    public const ROLES = [User::ROLE_EMPLOYEE, User::ROLE_HRD, User::ROLE_DIRECTOR, User::ROLE_FINANCE, User::ROLE_MAINTENANCE];

    /**
     * @return array<string, string>
     */
    public static function featureOptions(): array
    {
        return array_map(fn (array $feature): string => $feature['label'], self::FEATURES);
    }

    public static function featureForModel(string $class): ?string
    {
        foreach (self::FEATURES as $key => $feature) {
            if (in_array($class, $feature['models'], true)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Menu tampil bila minimal satu peran user mengizinkan dan level jabatannya juga mengizinkan.
     */
    public static function allows(?User $user, string $feature): bool
    {
        // Fitur yang dimatikan Tim IT di halaman Fitur Aktif hilang untuk semua orang, termasuk Tim IT sendiri.
        if (! FeatureSwitch::isEnabled($feature)) {
            return false;
        }

        if ($user === null || $user->hasRole(User::ROLE_SUPER_ADMIN) || $user->isSecurityGuard()) {
            return true;
        }

        $rules = self::rules();
        $roles = array_values(array_intersect($user->getRoleNames()->all(), self::ROLES));

        if ($roles !== [] && collect($roles)->every(fn (string $role): bool => ($rules['roles'][$role][$feature] ?? true) === false)) {
            return false;
        }

        $employee = $user->employee;

        if ($employee === null) {
            return true;
        }

        // Aturan per jabatan (menu Jabatan) didahulukan; jabatan yang belum pernah diatur mengikuti aturan level lama.
        $positionRules = $employee->position_id !== null ? ($rules['positions'][$employee->position_id] ?? null) : null;

        if ($positionRules !== null) {
            return ($positionRules[$feature] ?? true) !== false;
        }

        return ($rules['levels'][$employee->positionLevel()->value][$feature] ?? true) !== false;
    }

    /**
     * @return array{roles: array<string, array<string, bool>>, levels: array<int|string, array<string, bool>>, positions: array<int|string, array<string, bool>>}
     */
    public static function rules(): array
    {
        $stored = Setting::get(self::SETTING_KEY);

        return ['roles' => (array) ($stored['roles'] ?? []), 'levels' => (array) ($stored['levels'] ?? []), 'positions' => (array) ($stored['positions'] ?? [])];
    }

    /**
     * Menyimpan dari daftar menu yang dicentang (aktif) per peran dan per level. Peran/level yang tidak dikirim dianggap semua aktif.
     *
     * @param  array<string, list<string>>  $enabledByRole
     * @param  array<int|string, list<string>>  $enabledByLevel
     * @param  array<int|string, list<string>>|null  $enabledByPosition  menu aktif per ID jabatan; null = aturan jabatan tidak diubah
     */
    public static function save(array $enabledByRole, array $enabledByLevel, ?array $enabledByPosition = null): void
    {
        $current = self::rules();
        $toRules = fn (array $enabled): array => collect(array_keys(self::FEATURES))
            ->reject(fn (string $feature): bool => in_array($feature, $enabled, true))
            ->mapWithKeys(fn (string $feature): array => [$feature => false])
            ->all();

        Setting::put(self::SETTING_KEY, [
            'roles' => collect(self::ROLES)->mapWithKeys(fn (string $role): array => [$role => $toRules($enabledByRole[$role] ?? array_keys(self::FEATURES))])->filter()->all(),
            'levels' => collect(PositionLevel::cases())->mapWithKeys(fn (PositionLevel $level): array => [$level->value => $toRules($enabledByLevel[$level->value] ?? array_keys(self::FEATURES))])->filter()->all(),
            // Disimpan untuk setiap jabatan yang dikirim (juga bila semua menu aktif), supaya jelas jabatan itu sudah diatur sendiri.
            'positions' => $enabledByPosition === null
                ? $current['positions']
                : collect($enabledByPosition)->mapWithKeys(fn (array $enabled, int|string $positionId): array => [(int) $positionId => $toRules($enabled)])->all(),
        ]);
    }

    /**
     * Status setiap fitur untuk user ini, dikirim ke aplikasi HP supaya menunya sama dengan website.
     *
     * @return array<string, bool>
     */
    public static function featureMapFor(?User $user): array
    {
        return collect(array_keys(self::FEATURES))->mapWithKeys(fn (string $feature): array => [$feature => self::allows($user, $feature)])->all();
    }

    /**
     * @return list<string>
     */
    public static function enabledForPosition(Position $position): array
    {
        return array_key_exists($position->id, self::rules()['positions'])
            ? self::enabledFor('positions', $position->id)
            : self::enabledFor('levels', ($position->level ?? PositionLevel::Staff)->value);
    }

    /**
     * @return list<string>
     */
    public static function enabledFor(string $group, int|string $key): array
    {
        $rules = self::rules()[$group][$key] ?? [];

        return array_values(array_filter(array_keys(self::FEATURES), fn (string $feature): bool => ($rules[$feature] ?? true) !== false));
    }
}
