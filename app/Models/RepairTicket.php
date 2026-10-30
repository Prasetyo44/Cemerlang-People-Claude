<?php

namespace App\Models;

use App\Enums\RepairAssetCondition;
use App\Enums\RepairAssetType;
use App\Enums\RepairMethod;
use App\Enums\RepairPriority;
use App\Enums\RepairTicketStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * e-Tiket perbaikan alat, mesin, kendaraan, atau fasilitas. Dibuat Kepala/Manager, ditangani teknisi Maintenance,
 * lalu hasilnya diverifikasi pemohon (bukan oleh pelaksana sendiri).
 */
#[Fillable([
    'code', 'requester_employee_id', 'department_id', 'asset_type', 'asset_name', 'asset_code', 'location', 'incident_date',
    'priority', 'asset_condition', 'description', 'impact', 'contact', 'status', 'method', 'diagnosis', 'plan',
    'pic_employee_id', 'target_date', 'estimated_cost', 'vendor', 'vendor_contact', 'vendor_handover', 'assessed_at',
    'work_done', 'test_result', 'actual_cost', 'completed_at', 'completed_by_user_id', 'closed_at', 'created_by_user_id',
])]
class RepairTicket extends Model
{
    protected function casts(): array
    {
        return [
            'asset_type' => RepairAssetType::class,
            'priority' => RepairPriority::class,
            'asset_condition' => RepairAssetCondition::class,
            'status' => RepairTicketStatus::class,
            'method' => RepairMethod::class,
            'incident_date' => 'immutable_date',
            'target_date' => 'immutable_date',
            'estimated_cost' => 'integer',
            'actual_cost' => 'integer',
            'assessed_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'requester_employee_id');
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function pic(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'pic_employee_id');
    }

    /**
     * @return HasMany<RepairTicketEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(RepairTicketEvent::class)->latest('id');
    }

    /**
     * @return HasMany<PurchaseRequest, $this>
     */
    public function purchases(): HasMany
    {
        return $this->hasMany(PurchaseRequest::class);
    }

    /**
     * Purchase yang masih berjalan atau sudah selesai untuk tiket "pengadaan".
     */
    public function activePurchase(): ?PurchaseRequest
    {
        return $this->purchases->first(fn (PurchaseRequest $purchase): bool => $purchase->isActive());
    }

    /**
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function isOverdue(): bool
    {
        return $this->target_date !== null
            && in_array($this->status, RepairTicketStatus::handling(), true)
            && $this->target_date->lessThan(today());
    }
}
