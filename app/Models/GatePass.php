<?php

namespace App\Models;

use App\Enums\GatePassKind;
use App\Enums\GateVehicleType;
use Database\Factories\GatePassFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Catatan pos security untuk orang/kendaraan yang keluar area perusahaan dan saat kembali, lengkap dengan foto.
 */
#[Fillable([
    'code', 'kind', 'employee_id', 'person_name', 'employee_request_id', 'without_permit', 'vehicle_type', 'is_company_vehicle',
    'vehicle_plate', 'driver_name', 'delivery_note_number', 'destination', 'purpose', 'goods',
    'out_at', 'out_by_user_id', 'out_note', 'in_at', 'in_by_user_id', 'in_note',
])]
class GatePass extends Model
{
    /** @use HasFactory<GatePassFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'kind' => GatePassKind::class,
            'vehicle_type' => GateVehicleType::class,
            'without_permit' => 'boolean',
            'is_company_vehicle' => 'boolean',
            'out_at' => 'immutable_datetime',
            'in_at' => 'immutable_datetime',
        ];
    }

    /**
     * @param  Builder<GatePass>  $query
     */
    public function scopeOutside(Builder $query): void
    {
        $query->whereNull('in_at');
    }

    public function isOutside(): bool
    {
        return $this->in_at === null;
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /**
     * @return BelongsTo<EmployeeRequest, $this>
     */
    public function employeeRequest(): BelongsTo
    {
        return $this->belongsTo(EmployeeRequest::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function outBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'out_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'in_by_user_id');
    }

    /**
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
