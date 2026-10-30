<?php

namespace App\Models;

use App\Enums\InventoryCondition;
use App\Enums\LoanStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Peminjaman satu barang inventaris. Pihak yang terlibat sengaja dipisah: peminjam, petugas penyerah dari
 * departemen pemilik, dan pejabat yang mengetahui (Manager/GM/Direksi) tidak boleh orang yang sama.
 */
#[Fillable([
    'code', 'inventory_item_id', 'quantity', 'borrower_employee_id', 'handover_employee_id', 'approver_employee_id',
    'start_date', 'due_date', 'purpose', 'location', 'accessories', 'status', 'decision_note', 'decided_at',
    'handover_note', 'handed_over_at', 'receipt_method', 'received_at', 'return_condition', 'return_note', 'returned_at',
    'returned_to_user_id', 'created_by_user_id',
])]
class InventoryLoan extends Model
{
    use LogsActivity;

    public const RECEIPT_BY_BORROWER = 'konfirmasi_peminjam';

    public const RECEIPT_PHYSICAL = 'tanda_terima_fisik';

    protected function casts(): array
    {
        return [
            'status' => LoanStatus::class,
            'return_condition' => InventoryCondition::class,
            'quantity' => 'integer',
            'start_date' => 'immutable_date',
            'due_date' => 'immutable_date',
            'decided_at' => 'immutable_datetime',
            'handed_over_at' => 'immutable_datetime',
            'received_at' => 'immutable_datetime',
            'returned_at' => 'immutable_datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'decision_note', 'handover_note', 'receipt_method', 'return_condition', 'return_note'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    /**
     * @return BelongsTo<InventoryItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function borrower(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'borrower_employee_id');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function handover(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'handover_employee_id');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'approver_employee_id');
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
        return in_array($this->status, [LoanStatus::AwaitingReceipt, LoanStatus::OnLoan], true) && $this->due_date->lessThan(today());
    }

    /**
     * @return list<int>
     */
    public function involvedEmployeeIds(): array
    {
        return [$this->borrower_employee_id, $this->handover_employee_id, $this->approver_employee_id];
    }
}
