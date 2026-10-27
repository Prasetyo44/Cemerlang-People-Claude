<?php

namespace Database\Seeders;

use App\Enums\ApproverType;
use App\Enums\PositionLevel;
use App\Enums\RequestKind;
use App\Models\ApprovalRule;
use App\Models\User;
use Illuminate\Database\Seeder;

class ApprovalRuleSeeder extends Seeder
{
    /**
     * Alur standar dari Cemerlang People lama: atasan langsung lalu HRD. Sakit tidak perlu approval.
     */
    public function run(): void
    {
        $supervisorThenHrd = [
            ['label' => 'Atasan', 'approver_type' => ApproverType::Supervisor],
            ['label' => 'HRD', 'approver_type' => ApproverType::Role, 'role_name' => User::ROLE_HRD],
        ];

        $this->rule('Cuti: Atasan lalu HRD', RequestKind::Leave, $supervisorThenHrd);
        $this->rule('Izin: Atasan lalu HRD', RequestKind::Permission, $supervisorThenHrd);
        $this->rule('Dinas Luar: Atasan lalu HRD', RequestKind::FieldDuty, $supervisorThenHrd);
        $this->rule('Koreksi Absensi: Atasan lalu HRD', RequestKind::AttendanceCorrection, $supervisorThenHrd);
        $this->rule('Sakit: tanpa approval (cukup foto SKD)', RequestKind::Sick, []);
        $this->rule('Lembur (SPL): Manager lalu HRD', RequestKind::Overtime, [
            ['label' => 'Manager', 'approver_type' => ApproverType::FirstSupervisorAtLevel, 'position_level' => PositionLevel::Manager],
            ['label' => 'HRD', 'approver_type' => ApproverType::Role, 'role_name' => User::ROLE_HRD],
        ]);
        $this->rule('Reimbursement: Atasan lalu GM/Direksi', RequestKind::Reimbursement, [
            ['label' => 'Atasan', 'approver_type' => ApproverType::Supervisor],
            ['label' => 'GM/Direksi', 'approver_type' => ApproverType::FirstSupervisorAtLevel, 'position_level' => PositionLevel::GeneralManager],
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $steps
     */
    private function rule(string $name, RequestKind $kind, array $steps): void
    {
        $rule = ApprovalRule::query()->firstOrCreate(
            ['request_kind' => $kind, 'department_id' => null, 'min_position_level' => null, 'max_position_level' => null],
            ['name' => $name, 'priority' => 0, 'is_active' => true],
        );

        if ($rule->steps()->exists()) {
            return;
        }

        foreach ($steps as $index => $step) {
            $rule->steps()->create([...$step, 'sort_order' => $index + 1]);
        }
    }
}
