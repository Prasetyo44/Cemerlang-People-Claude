<?php

namespace App\Models;

use App\Enums\PurchaseStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Pengajuan pembelian barang nonbahan baku. Diketahui atasan, disetujui GM/Direksi, lalu ditindaklanjuti HRD/GA
 * sampai barang diterima dan invoice cocok dengan PO.
 */
#[Fillable([
    'code', 'requester_employee_id', 'department_id', 'repair_ticket_id', 'needed_date', 'is_urgent', 'purpose',
    'delivery_location', 'vendor_suggestion', 'vendor_url', 'extra_cost', 'total', 'status', 'supervisor_employee_id',
    'supervisor_decided_at', 'final_approver_employee_id', 'approved_at', 'approved_by_user_id', 'decision_note',
    'supplier', 'order_number', 'quotations', 'selection_reason', 'actual_cost', 'received_by_name', 'received_on',
    'invoice_number', 'invoice_amount', 'completed_at', 'created_by_user_id',
])]
class PurchaseRequest extends Model
{
    protected function casts(): array
    {
        return [
            'status' => PurchaseStatus::class,
            'needed_date' => 'immutable_date',
            'received_on' => 'immutable_date',
            'is_urgent' => 'boolean',
            'extra_cost' => 'integer',
            'total' => 'integer',
            'actual_cost' => 'integer',
            'invoice_amount' => 'integer',
            'quotations' => 'array',
            'supervisor_decided_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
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
    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'supervisor_employee_id');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function finalApprover(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'final_approver_employee_id');
    }

    /**
     * @return BelongsTo<RepairTicket, $this>
     */
    public function repairTicket(): BelongsTo
    {
        return $this->belongsTo(RepairTicket::class);
    }

    /**
     * @return HasMany<PurchaseRequestLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseRequestLine::class);
    }

    /**
     * @return HasMany<PurchaseRequestEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(PurchaseRequestEvent::class)->latest('id');
    }

    /**
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function isActive(): bool
    {
        return ! in_array($this->status, [PurchaseStatus::Rejected, PurchaseStatus::Cancelled], true);
    }
}
