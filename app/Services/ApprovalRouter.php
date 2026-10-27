<?php

namespace App\Services;

use App\Enums\ApproverType;
use App\Enums\PositionLevel;
use App\Enums\RequestKind;
use App\Exceptions\BusinessRuleException;
use App\Models\ApprovalRule;
use App\Models\ApprovalRuleStep;
use App\Models\Employee;

/**
 * Menentukan tahapan approval untuk pengajuan seorang karyawan berdasarkan aturan di panel.
 */
class ApprovalRouter
{
    /**
     * Orang yang sama pada dua tahap berurutan (misal atasan langsung sekaligus GM) cukup menyetujui sekali.
     *
     * @return list<array{label: string, approver_employee_id: int|null, approver_role: string|null}>
     */
    public function resolve(Employee $employee, RequestKind $kind): array
    {
        $rule = $this->matchingRule($employee, $kind);

        if ($rule === null) {
            throw new BusinessRuleException("Belum ada aturan approval untuk {$kind->getLabel()}. Minta HRD/IT menambahkannya di menu Aturan Approval.");
        }

        $steps = [];

        foreach ($rule->steps as $ruleStep) {
            foreach ($this->resolveStep($employee, $ruleStep) as $step) {
                $previous = $steps === [] ? null : $steps[array_key_last($steps)];

                if ($previous !== null && $step['approver_employee_id'] !== null && $previous['approver_employee_id'] === $step['approver_employee_id']) {
                    $steps[array_key_last($steps)]['label'] = $previous['label'].' / '.$step['label'];

                    continue;
                }

                $steps[] = $step;
            }
        }

        return $steps;
    }

    public function matchingRule(Employee $employee, RequestKind $kind): ?ApprovalRule
    {
        $employee->loadMissing(['position', 'department.parent']);

        return ApprovalRule::query()
            ->where('request_kind', $kind)
            ->where('is_active', true)
            ->with('steps')
            ->get()
            ->filter(fn (ApprovalRule $rule): bool => $rule->matches($employee))
            ->sortByDesc(fn (ApprovalRule $rule): array => [
                $rule->priority,
                $rule->department_id !== null ? 1 : 0,
                ($rule->min_position_level !== null ? 1 : 0) + ($rule->max_position_level !== null ? 1 : 0),
            ])
            ->first();
    }

    /**
     * @return list<array{label: string, approver_employee_id: int|null, approver_role: string|null}>
     */
    private function resolveStep(Employee $employee, ApprovalRuleStep $step): array
    {
        return match ($step->approver_type) {
            ApproverType::Supervisor => [$this->employeeStep($step->label, $this->requireSupervisor($employee))],
            ApproverType::FirstSupervisorAtLevel => [$this->employeeStep($step->label, $this->firstSupervisorAtLevel($employee, $this->requireLevel($step)))],
            ApproverType::SupervisorChainToLevel => $this->supervisorChain($employee, $step),
            ApproverType::Role => [['label' => $step->label, 'approver_employee_id' => null, 'approver_role' => $step->role_name]],
            ApproverType::Employee => [$this->employeeStep($step->label, $this->requireEmployee($employee, $step))],
        };
    }

    /**
     * @return array{label: string, approver_employee_id: int, approver_role: null}
     */
    private function employeeStep(string $label, Employee $approver): array
    {
        return ['label' => $label, 'approver_employee_id' => $approver->id, 'approver_role' => null];
    }

    private function requireSupervisor(Employee $employee): Employee
    {
        return $employee->activeSupervisor()
            ?? throw new BusinessRuleException("Atasan untuk {$employee->name} belum diatur. Minta HRD mengisi atasan di data karyawan.");
    }

    private function requireLevel(ApprovalRuleStep $step): PositionLevel
    {
        return $step->position_level
            ?? throw new BusinessRuleException("Tahap \"{$step->label}\" belum diisi jenjang jabatannya.");
    }

    private function requireEmployee(Employee $requester, ApprovalRuleStep $step): Employee
    {
        $approver = $step->employee;

        if ($approver === null || ! $approver->is_active) {
            throw new BusinessRuleException("Penyetuju untuk tahap \"{$step->label}\" tidak aktif. Perbarui aturan approval.");
        }

        if ($approver->is($requester)) {
            return $this->requireSupervisor($requester);
        }

        return $approver;
    }

    private function firstSupervisorAtLevel(Employee $employee, PositionLevel $level): Employee
    {
        foreach ($this->supervisorsAbove($employee) as $supervisor) {
            if ($supervisor->positionLevel()->value >= $level->value) {
                return $supervisor;
            }
        }

        throw new BusinessRuleException("Tidak ditemukan atasan berjenjang {$level->getLabel()} atau lebih tinggi untuk {$employee->name}. Periksa struktur atasan.");
    }

    /**
     * @return list<array{label: string, approver_employee_id: int, approver_role: null}>
     */
    private function supervisorChain(Employee $employee, ApprovalRuleStep $step): array
    {
        $level = $this->requireLevel($step);
        $steps = [];

        foreach ($this->supervisorsAbove($employee) as $supervisor) {
            $steps[] = $this->employeeStep($step->label.' ('.$supervisor->position?->name.')', $supervisor);

            if ($supervisor->positionLevel()->value >= $level->value) {
                return $steps;
            }
        }

        throw new BusinessRuleException("Rantai atasan {$employee->name} tidak sampai ke jenjang {$level->getLabel()}. Periksa struktur atasan.");
    }

    /**
     * @return list<Employee>
     */
    private function supervisorsAbove(Employee $employee): array
    {
        $chain = [];
        $visited = [$employee->id];
        $current = $employee->activeSupervisor();

        while ($current !== null && ! in_array($current->id, $visited, true)) {
            $chain[] = $current;
            $visited[] = $current->id;
            $current = $current->activeSupervisor();
        }

        return $chain;
    }
}
