<?php

namespace App\Models;

use App\Enums\MovementStatus;
use App\Enums\MovementType;
use Database\Factories\EmployeeMovementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Usulan mutasi/promosi/demosi/rotasi satu karyawan. Disetujui Direksi, lalu otomatis berlaku pada tanggalnya dan SK bisa dicetak.
 */
#[Fillable([
    'number', 'employee_id', 'type', 'effective_date',
    'from_branch_id', 'to_branch_id', 'from_department_id', 'to_department_id',
    'from_position_id', 'to_position_id', 'from_supervisor_id', 'to_supervisor_id',
    'reason', 'status', 'requested_by_user_id', 'decided_by_user_id', 'decided_at', 'decision_note', 'signer_employee_id', 'applied_at',
])]
class EmployeeMovement extends Model
{
    /** @use HasFactory<EmployeeMovementFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'type' => MovementType::class,
            'status' => MovementStatus::class,
            'effective_date' => 'immutable_date',
            'decided_at' => 'immutable_datetime',
            'applied_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function fromBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'from_branch_id');
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function toBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'to_branch_id');
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function fromDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'from_department_id');
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function toDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'to_department_id');
    }

    /**
     * @return BelongsTo<Position, $this>
     */
    public function fromPosition(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'from_position_id');
    }

    /**
     * @return BelongsTo<Position, $this>
     */
    public function toPosition(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'to_position_id');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function fromSupervisor(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'from_supervisor_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function toSupervisor(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'to_supervisor_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_user_id');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function signer(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'signer_employee_id');
    }

    /**
     * Ringkasan perubahan, misalnya ["Jabatan: Staff QC → Kepala QC", "Departemen: QC → Produksi"].
     *
     * @return list<string>
     */
    public function changes(): array
    {
        $line = fn (string $label, ?Model $from, ?Model $to, string $attribute = 'name'): ?string => $to === null ? null : $label.': '.($from?->{$attribute} ?? '-').' → '.$to->{$attribute};

        return array_values(array_filter([
            $line('Jabatan', $this->fromPosition, $this->toPosition),
            $line('Departemen', $this->fromDepartment, $this->toDepartment),
            $line('Cabang', $this->fromBranch, $this->toBranch),
            $line('Atasan langsung', $this->fromSupervisor, $this->toSupervisor),
        ]));
    }
}
