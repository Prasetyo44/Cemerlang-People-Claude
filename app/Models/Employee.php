<?php

namespace App\Models;

use App\Enums\AttendanceMode;
use App\Enums\BiodataStatus;
use App\Enums\EmploymentType;
use App\Enums\PositionLevel;
use App\Services\MachineLogIngestor;
use App\Services\ShiftRoster;
use Carbon\CarbonImmutable;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable([
    'user_id', 'nik', 'name', 'email', 'phone', 'gender', 'birth_date',
    'branch_id', 'department_id', 'position_id', 'supervisor_id', 'shift_id',
    'employment_type', 'attendance_mode', 'machine_pin', 'join_date', 'contract_end_date', 'probation_end_date', 'resign_date', 'is_active',
])]
class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected static function booted(): void
    {
        static::saved(function (Employee $employee): void {
            if ($employee->wasChanged('machine_pin') || ($employee->wasRecentlyCreated && $employee->machine_pin !== null)) {
                app(MachineLogIngestor::class)->linkUnmappedLogs($employee);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'birth_date' => 'immutable_date',
            'join_date' => 'immutable_date',
            'contract_end_date' => 'immutable_date',
            'probation_end_date' => 'immutable_date',
            'resign_date' => 'immutable_date',
            'employment_type' => EmploymentType::class,
            'attendance_mode' => AttendanceMode::class,
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    /**
     * @return HasMany<EmployeeDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class);
    }

    /**
     * @return HasMany<EmployeeMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(EmployeeMovement::class);
    }

    /**
     * @return HasMany<EmployeeEvaluation, $this>
     */
    public function evaluations(): HasMany
    {
        return $this->hasMany(EmployeeEvaluation::class);
    }

    /**
     * @return HasMany<TrainingParticipant, $this>
     */
    public function trainingParticipations(): HasMany
    {
        return $this->hasMany(TrainingParticipant::class);
    }

    /**
     * @return HasMany<EmployeeLoan, $this>
     */
    public function loans(): HasMany
    {
        return $this->hasMany(EmployeeLoan::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<Position, $this>
     */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'supervisor_id');
    }

    /**
     * @return HasMany<Employee, $this>
     */
    public function subordinates(): HasMany
    {
        return $this->hasMany(Employee::class, 'supervisor_id');
    }

    /**
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /**
     * Shift pada tanggal ini: jadwal di menu Jadwal Shift bila ada, selain itu shift tetap. Null bila libur terjadwal.
     */
    public function shiftOn(CarbonImmutable $date): ?Shift
    {
        return app(ShiftRoster::class)->shiftOn($this, $date);
    }

    /**
     * @return HasMany<ShiftSchedule, $this>
     */
    public function shiftSchedules(): HasMany
    {
        return $this->hasMany(ShiftSchedule::class);
    }

    /**
     * @return HasMany<Attendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /**
     * @return HasMany<LeaveBalance, $this>
     */
    public function leaveBalances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    /**
     * @return HasMany<EmployeeRequest, $this>
     */
    public function requests(): HasMany
    {
        return $this->hasMany(EmployeeRequest::class);
    }

    /**
     * @return HasOne<EmployeeBiodata, $this>
     */
    public function biodata(): HasOne
    {
        return $this->hasOne(EmployeeBiodata::class);
    }

    public function biodataStatus(): BiodataStatus
    {
        return $this->biodata?->status ?? BiodataStatus::Empty;
    }

    /**
     * @return HasOne<EmployeePayrollProfile, $this>
     */
    public function payrollProfile(): HasOne
    {
        return $this->hasOne(EmployeePayrollProfile::class);
    }

    public function positionLevel(): PositionLevel
    {
        return $this->position?->level ?? PositionLevel::Staff;
    }

    /**
     * Atasan langsung yang masih aktif. Melewati atasan nonaktif ke atasan berikutnya.
     */
    public function activeSupervisor(): ?Employee
    {
        $visited = [$this->id];
        $supervisor = $this->supervisor;

        while ($supervisor !== null && ! $supervisor->is_active) {
            if (in_array($supervisor->id, $visited, true)) {
                return null;
            }

            $visited[] = $supervisor->id;
            $supervisor = $supervisor->supervisor;
        }

        return $supervisor !== null && ! in_array($supervisor->id, $visited, true) ? $supervisor : null;
    }
}
