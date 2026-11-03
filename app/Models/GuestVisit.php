<?php

namespace App\Models;

use App\Enums\GuestVisitSource;
use App\Enums\GuestVisitStatus;
use Database\Factories\GuestVisitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kunjungan customer/tamu ke perusahaan. Customer bisa mengisi sendiri lewat form website (tanpa login), datanya
 * langsung masuk ke aplikasi dan hanya bisa dilihat/diubah HRD dan Tim IT.
 */
#[Fillable([
    'code', 'status', 'source', 'visitor_name', 'company_name', 'phone', 'email', 'visitor_count', 'host_name', 'host_employee_id',
    'planned_at', 'purpose', 'vehicle_plate', 'internal_note', 'arrived_at', 'left_at', 'created_by_user_id', 'updated_by_user_id', 'submitted_ip',
])]
class GuestVisit extends Model
{
    /** @use HasFactory<GuestVisitFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => GuestVisitStatus::class,
            'source' => GuestVisitSource::class,
            'visitor_count' => 'integer',
            'planned_at' => 'immutable_datetime',
            'arrived_at' => 'immutable_datetime',
            'left_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function hostEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'host_employee_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }
}
