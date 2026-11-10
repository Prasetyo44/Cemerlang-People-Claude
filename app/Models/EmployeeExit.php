<?php

namespace App\Models;

use App\Enums\ExitStatus;
use App\Enums\ExitType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Proses karyawan keluar. Daftar pengembalian (checklist) berisi barang/akses yang harus beres sebelum akun dinonaktifkan.
 */
#[Fillable([
    'code', 'employee_id', 'type', 'status', 'submitted_on', 'last_working_day', 'reason', 'checklist', 'hrd_note',
    'decision_note', 'decided_by_user_id', 'decided_at', 'completed_at', 'completed_by_user_id', 'experience_letter_id', 'created_by_user_id',
])]
class EmployeeExit extends Model
{
    protected function casts(): array
    {
        return [
            'type' => ExitType::class,
            'status' => ExitStatus::class,
            'submitted_on' => 'immutable_date',
            'last_working_day' => 'immutable_date',
            'checklist' => 'array',
            'decided_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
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
     * @return BelongsTo<HrLetter, $this>
     */
    public function experienceLetter(): BelongsTo
    {
        return $this->belongsTo(HrLetter::class, 'experience_letter_id');
    }

    /**
     * @return list<array{item: string, done: bool}>
     */
    public function checklistItems(): array
    {
        return array_values(array_map(fn (array $row): array => ['item' => (string) $row['item'], 'done' => (bool) ($row['done'] ?? false)], (array) $this->checklist));
    }

    public function pendingChecklistCount(): int
    {
        return count(array_filter($this->checklistItems(), fn (array $row): bool => ! $row['done']));
    }
}
