<?php

namespace App\Models;

use App\Enums\LeaveCategory;
use App\Models\Concerns\RecordsChanges;
use Database\Factories\LeaveTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'name', 'category', 'deducts_balance', 'requires_attachment', 'max_days', 'is_active'])]
class LeaveType extends Model
{
    /** @use HasFactory<LeaveTypeFactory> */
    use HasFactory, RecordsChanges;

    protected function casts(): array
    {
        return [
            'category' => LeaveCategory::class,
            'deducts_balance' => 'boolean',
            'requires_attachment' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Aturan tetap: hanya Sakit yang memakai lampiran foto (SKD). Cuti, izin, dinas luar, dan training cukup alasan.
     */
    public function needsAttachment(): bool
    {
        return $this->category === LeaveCategory::Sick;
    }
}
